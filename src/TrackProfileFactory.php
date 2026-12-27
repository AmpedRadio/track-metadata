<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use Mavrck\MusicianProfiler\Audio\AudioFile;
use Mavrck\MusicianProfiler\Config\FeaturedArtistPlacement;
use Mavrck\MusicianProfiler\Config\ProfilerConfig;
use Mavrck\MusicianProfiler\Content\ContentClassification;
use Mavrck\MusicianProfiler\Name\ParsedName;
use Mavrck\MusicianProfiler\Name\TrackNameParser;
use Mavrck\MusicianProfiler\Name\TrackVersion;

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
     * @param array{isrc?: string|null, genre?: string|null, label?: string|null, year?: int|null, trackNumber?: int|null, trackTotal?: int|null, classification?: ContentClassification, file?: AudioFile} $details
     */
    public function create(?string $artist, ?string $title, ?string $album, array $details = []): TrackProfile
    {
        $parsedArtist = $this->names->artist($artist ?? '');
        $parsedTitle = $this->names->title($title ?? '');
        $featured = $this->unique([...$parsedArtist->featuredArtists, ...$parsedTitle->featuredArtists]);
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
     */
    public function rename(
        TrackProfile $track,
        string $artist,
        string $title,
        ?string $album,
        ?string $isrc,
        ?string $genre,
        ?int $year,
    ): TrackProfile {
        $renamed = $this->create($artist, $title, $album);
        $featured = $this->unique([...$renamed->featuredArtists, ...$track->featuredArtists]);
        $parsedTitle = new ParsedName($renamed->title ?? '', versions: $renamed->versions ?: $track->versions);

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
            label: $track->label,
            year: $year,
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
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function unique(array $names): array
    {
        $unique = [];

        foreach ($names as $name) {
            $unique[mb_strtolower($name)] ??= $name;
        }

        return array_values($unique);
    }

    private function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
