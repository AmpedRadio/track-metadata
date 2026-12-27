<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Lookup;

use Mavrck\MusicianProfiler\Config\ProfilerConfig;
use Mavrck\MusicianProfiler\Content\ContentType;
use Mavrck\MusicianProfiler\Exception\SourceUnavailableException;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\Link\ServiceLink;
use Mavrck\MusicianProfiler\Name\TrackVersion;
use Mavrck\MusicianProfiler\Name\VersionType;
use Mavrck\MusicianProfiler\Source\SourceInterface;
use Mavrck\MusicianProfiler\Source\TrackCandidate;
use Mavrck\MusicianProfiler\Source\TrackQuery;
use Mavrck\MusicianProfiler\TrackProfile;
use Mavrck\MusicianProfiler\TrackProfileFactory;

/**
 * Asks each source about a track, in order, and combines the answers that fit.
 */
final readonly class TrackLookup
{
    private const int CANDIDATES_PER_SOURCE = 5;

    private const float WORTH_MENTIONING = 0.3;

    /**
     * @param list<SourceInterface> $sources In order of preference.
     */
    public function __construct(
        private ProfilerConfig $config,
        private array $sources,
        private TrackProfileFactory $profiles,
        private MatchScorer $scorer = new MatchScorer(),
    ) {}

    public function find(TrackProfile $track, ?string $country = null, bool $evenIfNotSong = false): LookupResult
    {
        $country = strtoupper($country ?? $this->config->country);

        if ($track->artist === null || $track->title === null) {
            return new LookupResult($track, $track, $country);
        }

        if ($track->classification->type === ContentType::NotSong && ! $evenIfNotSong) {
            return new LookupResult($track, $track, $country, skipped: true);
        }

        $query = new TrackQuery(
            artist: $track->artist,
            title: $track->title,
            album: $track->album,
            isrc: $track->isrc,
            duration: $track->file?->duration,
            featuredArtists: $track->featuredArtists,
            versions: array_map(static fn(TrackVersion $version): VersionType => $version->type, $track->versions),
            country: $country,
        );
        $matches = [];
        $candidates = [];
        $problems = [];

        foreach ($this->sources as $source) {
            try {
                $ranked = $this->rank($query, $source->search($query));
            } catch (SourceUnavailableException $exception) {
                $problems[$source->name()] = $exception->getMessage();

                continue;
            }

            array_push($candidates, ...array_slice($ranked, 0, self::CANDIDATES_PER_SOURCE));

            if ($ranked === [] || $ranked[0]->confidence < $this->config->minimumConfidence) {
                continue;
            }

            try {
                $matches[] = new TrackMatch($source->complete($ranked[0]->candidate), $ranked[0]->confidence);
            } catch (SourceUnavailableException $exception) {
                $problems[$source->name()] = $exception->getMessage();
                $matches[] = $ranked[0];
            }
        }

        usort($candidates, static fn(TrackMatch $a, TrackMatch $b): int => $b->confidence <=> $a->confidence);
        $found = array_map(static fn(TrackMatch $match): TrackCandidate => $match->candidate, $matches);

        return new LookupResult(
            track: $this->improve($track, $found),
            original: $track,
            country: $country,
            confidence: max([0.0, ...array_map(static fn(TrackMatch $match): float => $match->confidence, $matches)]),
            links: $this->links($found),
            artwork: array_merge(...array_map(static fn(TrackCandidate $candidate): array => $candidate->artwork, $found)),
            matches: $matches,
            candidates: $candidates,
            problems: $problems,
        );
    }

    /**
     * @param list<TrackCandidate> $candidates
     *
     * @return list<TrackMatch> Best first.
     */
    private function rank(TrackQuery $query, array $candidates): array
    {
        $ranked = array_map(
            fn(TrackCandidate $candidate): TrackMatch => new TrackMatch($candidate, round($this->scorer->score($query, $candidate), 3)),
            $candidates,
        );
        $ranked = array_filter($ranked, static fn(TrackMatch $match): bool => $match->confidence >= self::WORTH_MENTIONING);

        usort($ranked, static fn(TrackMatch $a, TrackMatch $b): int => [$b->confidence, $b->candidate->releaseCount] <=> [$a->confidence, $a->candidate->releaseCount]);

        return $ranked;
    }

    /**
     * Online names replace the track's own. Other details only fill gaps, since they can belong to another release.
     *
     * @param list<TrackCandidate> $found
     */
    private function improve(TrackProfile $track, array $found): TrackProfile
    {
        if ($found === []) {
            return $track;
        }

        $album = $track->album;

        foreach ($found as $candidate) {
            if ($candidate->album !== null && ($album === null || $this->scorer->areSimilar($album, $candidate->album))) {
                $album = $candidate->album;

                break;
            }
        }

        [$isrc, $genre, $year] = [$track->isrc, $track->genre, $track->year];

        foreach ($found as $candidate) {
            $isrc ??= $candidate->isrcs[0] ?? null;
            $genre ??= $candidate->genre;
            $year ??= $candidate->year;
        }

        return $this->profiles->rename(
            $track,
            artist: $found[0]->artist,
            title: $found[0]->title,
            album: $album,
            isrc: $isrc,
            genre: $genre,
            year: $year,
        );
    }

    /**
     * @param list<TrackCandidate> $found
     *
     * @return list<ServiceLink>
     */
    private function links(array $found): array
    {
        $links = [];

        foreach ($found as $candidate) {
            foreach ($candidate->links as $link) {
                $links[$link->service->value] ??= $link;
            }
        }

        $order = array_flip(array_column(Service::cases(), 'value'));
        uksort($links, static fn(string $a, string $b): int => $order[$a] <=> $order[$b]);

        return array_values($links);
    }
}
