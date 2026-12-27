<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use Mavrck\MusicianProfiler\File\AudioFile;
use Mavrck\MusicianProfiler\Text\Version;

/**
 * A track split into its parts, with a suggested way to display it.
 */
final readonly class TrackProfile
{
    /**
     * @param string|null $artist The main artist, without featured artists.
     * @param string|null $title The title, without featured artists or version labels.
     * @param list<string> $featuredArtists
     * @param list<Version> $versions
     * @param AudioFile|null $file The original, unchanged values, when the profile came from a file.
     */
    public function __construct(
        public ?string $artist,
        public ?string $title,
        public ?string $album,
        public ?string $displayArtist,
        public ?string $displayTitle,
        public string $originalArtist = '',
        public string $originalTitle = '',
        public array $featuredArtists = [],
        public array $versions = [],
        public ?string $isrc = null,
        public ?string $genre = null,
        public ?string $label = null,
        public ?int $year = null,
        public ?int $trackNumber = null,
        public ?int $trackTotal = null,
        public Classification $classification = new Classification(ContentType::Unknown),
        public ?AudioFile $file = null,
    ) {}
}
