<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Config\FeaturedArtistPlacement;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentClassification;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Name\TextDecoder;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\TrackVersion;

/**
 * Builds track profiles, so that every track is cleaned and displayed by the same rules.
 *
 * It has the names split into parts, merges the featured artists found in the artist and the title,
 * and puts the display values together. A featured artist who is already part of the main credit is not
 * repeated. Which version labels are shown, and where featured artists go, comes from ProfilerConfig.
 */
final readonly class TrackProfileFactory
{
    public function __construct(
        private ProfilerConfig $config,
        private TrackNameParser $names = new TrackNameParser(),
        private TextDecoder $decoder = new TextDecoder(),
    ) {}

    /**
     * @param float|null $duration In seconds.
     */
    public function create(
        ?string $artist,
        ?string $title,
        ?string $album = null,
        ?string $isrc = null,
        ?string $genre = null,
        ?string $label = null,
        ?int $year = null,
        ?float $duration = null,
        ?int $trackNumber = null,
        ?int $trackTotal = null,
        ContentClassification $classification = new ContentClassification(ContentType::Unknown),
        ?AudioFile $file = null,
        ?string $musicBrainzRecordingId = null,
        ?string $musicBrainzReleaseId = null,
    ): TrackProfile {
        $parsedArtist = $this->names->artist($artist ?? '');
        $parsedTitle = $this->names->title($title ?? '');
        $featured = $this->featured($parsedArtist->name, [...$parsedArtist->featuredArtists, ...$parsedTitle->featuredArtists]);

        return new TrackProfile(
            artist: $this->orNull($parsedArtist->name),
            title: $this->orNull($parsedTitle->name),
            album: $this->orNull($this->names->tidy($album ?? '')),
            displayArtist: $this->displayArtist($parsedArtist->name, $featured),
            displayTitle: $this->displayTitle($parsedTitle->name, $featured, $parsedTitle->versions),
            originalArtist: $this->decoder->decode($artist ?? ''),
            originalTitle: $this->decoder->decode($title ?? ''),
            featuredArtists: $featured,
            versions: $parsedTitle->versions,
            isrc: $isrc,
            genre: $genre,
            label: $label,
            year: $year,
            duration: $duration,
            trackNumber: $trackNumber,
            trackTotal: $trackTotal,
            classification: $classification,
            file: $file,
            musicBrainzRecordingId: $musicBrainzRecordingId,
            musicBrainzReleaseId: $musicBrainzReleaseId,
        );
    }

    /**
     * Uses better names for a track, and keeps its original ones.
     *
     * Version labels stay as they were, because a store may only have another version of the same song.
     *
     * @param bool $keepVersions False when the track had no title, and so no labels to keep.
     */
    public function rename(
        TrackProfile $track,
        string $artist,
        string $title,
        ?string $album,
        ?string $isrc,
        ?string $genre,
        ?int $year,
        bool $keepVersions = true,
    ): TrackProfile {
        $renamed = $this->create(artist: $artist, title: $title, album: $album);
        $versions = $keepVersions ? $track->versions : $renamed->versions;
        $featured = $this->featured($renamed->artist ?? '', [...$renamed->featuredArtists, ...$track->featuredArtists]);

        return new TrackProfile(
            artist: $renamed->artist,
            title: $renamed->title,
            album: $renamed->album,
            displayArtist: $this->displayArtist($renamed->artist ?? '', $featured),
            displayTitle: $this->displayTitle($renamed->title ?? '', $featured, $versions),
            originalArtist: $track->originalArtist,
            originalTitle: $track->originalTitle,
            featuredArtists: $featured,
            versions: $versions,
            isrc: $isrc,
            genre: $genre,
            label: $track->label,
            year: $year,
            duration: $track->duration,
            trackNumber: $track->trackNumber,
            trackTotal: $track->trackTotal,
            classification: $track->classification,
            file: $track->file,
            musicBrainzRecordingId: $track->musicBrainzRecordingId,
            musicBrainzReleaseId: $track->musicBrainzReleaseId,
        );
    }

    /**
     * @param list<string> $featured
     */
    private function displayArtist(string $name, array $featured): ?string
    {
        return $this->orNull($this->withFeatured($name, $featured, FeaturedArtistPlacement::WithArtist));
    }

    /**
     * @param list<string> $featured
     * @param list<TrackVersion> $versions
     */
    private function displayTitle(string $name, array $featured, array $versions): ?string
    {
        $title = $this->withFeatured($name, $featured, FeaturedArtistPlacement::WithTitle);

        foreach ($versions as $version) {
            if (! in_array($version->type, $this->config->hiddenVersions, true)) {
                $title .= " ({$version->label})";
            }
        }

        return $this->orNull($title);
    }

    /**
     * @param list<string> $featured
     */
    private function withFeatured(string $name, array $featured, FeaturedArtistPlacement $placement): string
    {
        return $name === '' || $featured === [] || $this->config->featuredArtistPlacement !== $placement
            ? $name
            : $name . ' feat. ' . implode(', ', $featured);
    }

    /**
     * Leaves out repeats, and anyone the main artist's name already mentions.
     *
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function featured(string $artist, array $names): array
    {
        $credited = array_map(mb_strtolower(...), $this->names->creditedNames($artist));
        $unique = [];

        foreach ($names as $name) {
            if (array_diff(array_map(mb_strtolower(...), $this->names->creditedNames($name)), $credited) !== []) {
                $unique[mb_strtolower($name)] ??= $name;
            }
        }

        return array_values($unique);
    }

    private function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
