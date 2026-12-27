<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * An artist and title found together in one text.
 */
final readonly class ArtistTitle
{
    public function __construct(
        public ?string $artist,
        public ?string $title,
    ) {}
}
