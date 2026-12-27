<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Config\FeaturedArtistPlacement;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentClassification;
use AmpedRadio\TrackMetadata\Name\ParsedName;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\TrackVersion;

/**
 * Splits names into their parts and decides how they are displayed.
 */
final readonly class TrackProfileFactory
{
    public function __construct(
        private ProfilerConfig $config,
        private TrackNameParser $names = new TrackNameParser(),
    ) {}

    /**
     * @param array{isrc?: string|null, genre?: string|null, label?: string|null, year?: int|null, duration?: float|null, trackNumber?: int|null, trackTotal?: int|null, classification?: ContentClassification, file?: AudioFile} $details
     */
    public function create(?string $artist, ?string $title, ?string $album, array $details = []): TrackProfile
    {
        $parsedArtist = $this->names->artist($artist ?? '');
        $parsedTitle = $this->names->title($title ?? '');
        $featured = $this->featured($parsedArtist->name, [...$parsedArtist->featuredArtists, ...$parsedTitle->featuredArtists]);
        $album = $this->names->tidy($album ?? '');

        return new TrackProfile(
            ...$details,
            artist: $this->orNull($parsedArtist->name),
            title: $this->orNull($parsedTitle->name),
            album: $this->orNull($album),
            displayArtist: $this->orNull($this->display($parsedArtist->name, $featured, FeaturedArtistPlacement::WithArtist)),
            displayTitle: $this->orNull($this->displayTitle($parsedTitle, $featured)),
            originalArtist: $artist ?? '',
            originalTitle: $title ?? '',
            featuredArtists: $featured,
            versions: $parsedTitle->versions,
        );
    }

    /**
     * Uses better names for a track, and keeps its original ones.
     *
     * Version labels stay as they were, because a store may only have another version of the same song.
     */
    public function rename(
        TrackProfile $track,
        string $artist,
        string $title,
        ?string $album,
        ?string $isrc,
        ?string $genre,
        ?int $year,
        ?string $label,
    ): TrackProfile {
        $renamed = $this->create($artist, $title, $album);
        $featured = $this->featured($renamed->artist ?? '', [...$renamed->featuredArtists, ...$track->featuredArtists]);
        $parsedTitle = new ParsedName($renamed->title ?? '', versions: $track->versions);

        return new TrackProfile(
            artist: $renamed->artist,
            title: $renamed->title,
            album: $renamed->album,
            displayArtist: $this->orNull($this->display($renamed->artist ?? '', $featured, FeaturedArtistPlacement::WithArtist)),
            displayTitle: $this->orNull($this->displayTitle($parsedTitle, $featured)),
            originalArtist: $track->originalArtist,
            originalTitle: $track->originalTitle,
            featuredArtists: $featured,
            versions: $parsedTitle->versions,
            isrc: $isrc,
            genre: $genre,
            label: $label,
            year: $year,
            duration: $track->duration,
            trackNumber: $track->trackNumber,
            trackTotal: $track->trackTotal,
            classification: $track->classification,
            file: $track->file,
        );
    }

    /**
     * @param list<string> $featured
     */
    private function displayTitle(ParsedName $title, array $featured): string
    {
        $shown = array_filter(
            $title->versions,
            fn(TrackVersion $version): bool => ! in_array($version->type, $this->config->hiddenVersions, true),
        );
        $labels = array_map(static fn(TrackVersion $version): string => " ({$version->label})", $shown);

        return $this->display($title->name, $featured, FeaturedArtistPlacement::WithTitle) . implode('', $labels);
    }

    /**
     * @param list<string> $featured
     */
    private function display(string $name, array $featured, FeaturedArtistPlacement $placement): string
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
