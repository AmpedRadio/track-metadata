<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Name\VersionType;

final readonly class TrackQuery
{
    /**
     * @param string $artist The main artist, without featured artists.
     * @param string $title The title, without version labels.
     * @param float|null $duration In seconds.
     * @param list<string> $featuredArtists
     * @param list<VersionType> $versions
     * @param string $country Two-letter country code.
     */
    public function __construct(
        public string $artist,
        public string $title,
        public ?string $album = null,
        public ?string $isrc = null,
        public ?float $duration = null,
        public array $featuredArtists = [],
        public array $versions = [],
        public string $country = 'US',
    ) {}
}
