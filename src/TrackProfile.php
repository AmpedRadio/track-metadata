<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Content\ContentClassification;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Name\TrackVersion;
use NoDiscard;

/**
 * A track split into its parts, with a suggested way to display it.
 */
final readonly class TrackProfile
{
    /**
     * @param string|null $artist The main artist, without featured artists.
     * @param string|null $title The title, without featured artists or version labels.
     * @param list<string> $featuredArtists
     * @param list<TrackVersion> $versions
     * @param float|null $duration In seconds.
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
        public ?float $duration = null,
        public ?int $trackNumber = null,
        public ?int $trackTotal = null,
        public ContentClassification $classification = new ContentClassification(ContentType::Unknown),
        public ?AudioFile $file = null,
    ) {}

    #[NoDiscard]
    public function withLabel(string $label): self
    {
        return clone($this, ['label' => $label]);
    }
}
