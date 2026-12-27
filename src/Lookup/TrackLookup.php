<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Lookup;

use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Name\TrackVersion;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\ArtistImageSourceInterface;
use AmpedRadio\TrackMetadata\Source\ArtworkSourceInterface;
use AmpedRadio\TrackMetadata\Source\LabelSourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\TrackProfile;
use AmpedRadio\TrackMetadata\TrackProfileFactory;

/**
 * Asks each source about a track, in order, and combines the answers that fit.
 */
final readonly class TrackLookup
{
    private const int CANDIDATES_PER_SOURCE = 5;

    private const float WORTH_MENTIONING = 0.3;

    /**
     * @param list<SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface> $sources In order of preference.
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
            duration: $track->duration,
            featuredArtists: $track->featuredArtists,
            versions: array_map(static fn(TrackVersion $version): VersionType => $version->type, $track->versions),
            country: $country,
        );
        $matches = [];
        $candidates = [];
        $problems = [];
        $rankings = [];
        $artwork = [];
        $searchable = array_filter($this->sources, static fn(object $source): bool => $source instanceof SourceInterface);

        foreach ($searchable as $index => $source) {
            try {
                $rankings[$index] = $this->rank($query, $source->search($query));
            } catch (SourceUnavailableException $exception) {
                $problems[$source->name()] = $exception->getMessage();
            }
        }

        $original = $this->originalRelease($rankings);
        $album = $track->album ?? $original?->album;

        foreach ($rankings as $index => $ranked) {
            $source = $searchable[$index];
            $ranked = $this->preferAlbum($ranked, $album);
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

            $artwork[$index] = $matches[count($matches) - 1]->candidate->artwork;
        }

        usort($candidates, static fn(TrackMatch $a, TrackMatch $b): int => $b->confidence <=> $a->confidence);
        $found = array_map(static fn(TrackMatch $match): TrackCandidate => $match->candidate, $matches);

        $improved = $this->improve($track, $found, $original);
        $release = $this->release($track, $improved, $found);
        $releaseGroupId = $release?->releaseGroupId;

        if ($this->config->includeLabel && $improved->label === null && $release?->releaseId !== null) {
            foreach ($searchable as $source) {
                try {
                    $label = $source->name() === $release->source && $source instanceof LabelSourceInterface ? $source->label($release->releaseId) : null;
                    $improved = $label === null ? $improved : $improved->withLabel($label);
                } catch (SourceUnavailableException $exception) {
                    $problems[$source->name()] = $exception->getMessage();
                }
            }
        }


        $artistId = array_find(array_column($found, 'artistId'), static fn(mixed $id): bool => $id !== null);
        $artistImages = [];

        foreach ($this->sources as $index => $source) {
            try {
                if ($source instanceof ArtworkSourceInterface && $releaseGroupId !== null) {
                    $artwork[$index] = $source->artwork($releaseGroupId);
                }

                if ($source instanceof ArtistImageSourceInterface && $artistId !== null) {
                    array_push($artistImages, ...$source->artistImages($artistId));
                }
            } catch (SourceUnavailableException $exception) {
                $problems[$source->name()] = $exception->getMessage();
            }
        }

        ksort($artwork);

        return new LookupResult(
            track: $improved,
            original: $track,
            country: $country,
            confidence: max([0.0, ...array_map(static fn(TrackMatch $match): float => $match->confidence, $matches)]),
            links: $this->links($found),
            artwork: array_merge(...array_values($artwork)),
            matches: $matches,
            candidates: $candidates,
            problems: $problems,
            artistImages: $artistImages,
        );
    }

    /**
     * The match whose album has the right cover and label, unless it would be a different album than the profile names.
     *
     * @param list<TrackCandidate> $found
     */
    private function release(TrackProfile $track, TrackProfile $improved, array $found): ?TrackCandidate
    {
        foreach ($found as $candidate) {
            // When the track named its album, the source already looked for that one.
            $fits = $track->album !== null || $this->scorer->isSameAlbum($improved->album ?? '', $candidate->album ?? '');

            if ($candidate->releaseGroupId !== null && $fits) {
                return $candidate;
            }
        }

        return null;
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
     * The best match that is known to come from the album the song first appeared on.
     *
     * @param array<int, list<TrackMatch>> $rankings
     */
    private function originalRelease(array $rankings): ?TrackCandidate
    {
        foreach ($rankings as $ranked) {
            $best = $ranked[0] ?? null;

            if ($best !== null && $best->confidence >= $this->config->minimumConfidence && $best->candidate->isOriginalAlbum) {
                return $best->candidate;
            }
        }

        return null;
    }

    /**
     * Among equally good matches, puts the ones from the given album first.
     *
     * @param list<TrackMatch> $ranked
     *
     * @return list<TrackMatch>
     */
    private function preferAlbum(array $ranked, ?string $album): array
    {
        if ($album !== null) {
            usort($ranked, fn(TrackMatch $a, TrackMatch $b): int => [$b->confidence, $this->scorer->albumFit($album, $b->candidate->album)]
                <=> [$a->confidence, $this->scorer->albumFit($album, $a->candidate->album)]);
        }

        return $ranked;
    }

    /**
     * Online names replace the track's own. Other details only fill gaps, since they can belong to another release.
     *
     * @param list<TrackCandidate> $found
     */
    private function improve(TrackProfile $track, array $found, ?TrackCandidate $original): TrackProfile
    {
        if ($found === []) {
            return $track;
        }

        $album = $track->album ?? $original?->album;

        foreach ($found as $candidate) {
            if ($candidate->album !== null && ($album === null || $this->scorer->areSimilar($album, $candidate->album))) {
                $album = $candidate->album;

                break;
            }
        }

        [$isrc, $genre, $year] = [$track->isrc, $track->genre, $track->year ?? $original?->year];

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
            label: $track->label,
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
