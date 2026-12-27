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
 *
 * It holds the same track in three forms, so that you decide what to show:
 *
 * - The parts: `artist`, `title`, `featuredArtists` and `versions`, each without the others.
 * - The suggestion: `displayArtist` and `displayTitle`, put together the way ProfilerConfig asks for.
 * - The original: `originalArtist` and `originalTitle` before any cleanup, and `file` with every tag.
 *
 * A value is null when it is not known. Profiles never change. A lookup returns a new one instead.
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
     * @param string|null $musicBrainzRecordingId As tagged in the file.
     * @param string|null $musicBrainzReleaseId The edition of the album, as tagged in the file.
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
        public ?string $musicBrainzRecordingId = null,
        public ?string $musicBrainzReleaseId = null,
    ) {}

    /**
     * Returns a copy with another record label. The profile itself does not change.
     */
    #[NoDiscard]
    public function withLabel(string $label): self
    {
        return clone($this, ['label' => $label]);
    }
}
