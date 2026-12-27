<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Lookup;

use AmpedRadio\TrackMetadata\Config\CountryCode;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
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
 *
 * 1. Every source that can search suggests recordings, and MatchScorer rates them.
 * 2. The best one from each source is accepted when it reaches `minimumConfidence`. Among equally good ones,
 *    the album that the track names is preferred, or else the album the song first came out on.
 * 3. The first accepted match supplies the artist and title. Other details only fill gaps, so what the
 *    track already had is kept.
 * 4. The matched album and artist are used to fetch the cover, the record label and artist pictures.
 *
 * An unavailable source is skipped and reported. It never stops the lookup.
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

    /**
     * @param string|null $country Two-letter code, instead of the configured one.
     *
     * @throws InvalidArgumentException when the country is not a two-letter code
     */
    public function find(TrackProfile $track, ?string $country = null, bool $evenIfNotSong = false): LookupResult
    {
        $country = $country === null ? $this->config->country : new CountryCode($country)->value;

        if ($track->artist === null || $track->title === null) {
            return new LookupResult(track: $track, original: $track, country: $country);
        }

        if ($track->classification->type === ContentType::NotSong && ! $evenIfNotSong) {
            return new LookupResult(track: $track, original: $track, country: $country, skipped: true);
        }

        $query = new TrackQuery(
            artist: $track->artist,
            title: $track->title,
            album: $track->album,
            isrc: $track->isrc,
            duration: $track->duration,
            featuredArtists: $track->featuredArtists,
            versions: $this->versionTypes($track),
            country: $country,
            musicBrainzRecordingId: $track->musicBrainzRecordingId,
            musicBrainzReleaseId: $track->musicBrainzReleaseId,
        );
        $log = new ProblemLog();

        $rankings = $this->search($query, $log);
        $original = $this->originalRelease($rankings);
        $album = $track->album ?? $original?->album;
        $rankings = array_map(fn(array $ranked): array => $this->preferAlbum($ranked, $album), $rankings);
        $matches = $this->bestMatches($rankings, $log);
        $found = array_values(array_map(static fn(TrackMatch $match): TrackCandidate => $match->candidate, $matches));

        $improved = $this->improve($track, $found, $original);
        $release = $this->release($track, $improved, $found);
        $improved = $this->addLabel($improved, $release, $log);
        $artwork = $this->artwork($matches, $release?->releaseGroupId, $log);
        $artistImages = $this->artistImages($found, $log);

        return new LookupResult(
            track: $improved,
            original: $track,
            country: $country,
            confidence: max([0.0, ...array_values(array_map(static fn(TrackMatch $match): float => $match->confidence, $matches))]),
            links: $this->links($found),
            artwork: $artwork,
            matches: array_values($matches),
            candidates: $this->suggestions($rankings),
            problems: $log->problems,
            artistImages: $artistImages,
        );
    }

    /**
     * @return list<VersionType>
     */
    private function versionTypes(TrackProfile $track): array
    {
        return array_map(static fn(TrackVersion $version): VersionType => $version->type, $track->versions);
    }

    /**
     * @return array<int, list<TrackMatch>> What each source suggested, best first, by the source's position.
     */
    private function search(TrackQuery $query, ProblemLog $log): array
    {
        $rankings = [];

        foreach ($this->sources as $index => $source) {
            if ($source instanceof SourceInterface) {
                $candidates = $log->attempt($source->name(), static fn(): array => $source->search($query), fallback: []);
                $rankings[$index] = $this->rank($query, $candidates);
            }
        }

        return $rankings;
    }

    /**
     * Takes the best suggestion from each source, if it is good enough, and has the source add its details.
     *
     * @param array<int, list<TrackMatch>> $rankings
     *
     * @return array<int, TrackMatch> By the source's position.
     */
    private function bestMatches(array $rankings, ProblemLog $log): array
    {
        $matches = [];

        foreach ($this->sources as $index => $source) {
            $best = array_first($rankings[$index] ?? []);

            if ($source instanceof SourceInterface && $best !== null && $best->confidence >= $this->config->minimumConfidence) {
                $matches[$index] = new TrackMatch(
                    candidate: $log->attempt($source->name(), static fn(): TrackCandidate => $source->complete($best->candidate), fallback: $best->candidate),
                    confidence: $best->confidence,
                );
            }
        }

        return $matches;
    }

    /**
     * @param array<int, list<TrackMatch>> $rankings
     *
     * @return list<TrackMatch> Best first.
     */
    private function suggestions(array $rankings): array
    {
        $suggestions = array_merge(...array_values(array_map(
            static fn(array $ranked): array => array_slice($ranked, 0, self::CANDIDATES_PER_SOURCE),
            $rankings,
        )));
        usort($suggestions, static fn(TrackMatch $a, TrackMatch $b): int => $b->confidence <=> $a->confidence);

        return $suggestions;
    }

    private function addLabel(TrackProfile $track, ?TrackCandidate $release, ProblemLog $log): TrackProfile
    {
        $releaseId = $release?->releaseId;

        if (! $this->config->includeLabel || $track->label !== null || $releaseId === null) {
            return $track;
        }

        foreach ($this->sources as $source) {
            if ($source instanceof SourceInterface && $source instanceof LabelSourceInterface && $source->name() === $release->source) {
                $label = $log->attempt($source->name(), static fn(): ?string => $source->label($releaseId), fallback: null);

                return $label === null ? $track : $track->withLabel($label);
            }
        }

        return $track;
    }

    /**
     * @param array<int, TrackMatch> $matches By the source's position.
     *
     * @return list<ArtworkLink> In the order of the sources.
     */
    private function artwork(array $matches, ?string $releaseGroupId, ProblemLog $log): array
    {
        $artwork = [];

        foreach ($this->sources as $index => $source) {
            $artwork[] = isset($matches[$index]) ? $matches[$index]->candidate->artwork : [];

            if ($source instanceof ArtworkSourceInterface && $releaseGroupId !== null) {
                $artwork[] = $log->attempt($source->name(), static fn(): array => $source->artwork($releaseGroupId), fallback: []);
            }
        }

        return array_merge(...$artwork);
    }

    /**
     * @param list<TrackCandidate> $found
     *
     * @return list<ArtistImage>
     */
    private function artistImages(array $found, ProblemLog $log): array
    {
        $artistId = array_find($found, static fn(TrackCandidate $candidate): bool => $candidate->artistId !== null)?->artistId;
        $images = [];

        if ($artistId === null) {
            return [];
        }

        foreach ($this->sources as $source) {
            if ($source instanceof ArtistImageSourceInterface) {
                $images[] = $log->attempt($source->name(), static fn(): array => $source->artistImages($artistId), fallback: []);
            }
        }

        return array_merge(...$images);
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
            fn(TrackCandidate $candidate): TrackMatch => new TrackMatch(
                candidate: $candidate,
                confidence: round($this->scorer->score($query, $candidate), precision: 3),
            ),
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
            $best = array_first($ranked);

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

        $versions = $this->versionTypes($track);
        [$isrc, $genre, $year] = [$track->isrc, $track->genre, $track->year ?? $original?->year];

        foreach ($found as $candidate) {
            // The code belongs to one exact recording, so another version's would be wrong.
            if ($this->scorer->isSameVersion($versions, $candidate)) {
                $isrc ??= array_first($candidate->isrcs);
            }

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
