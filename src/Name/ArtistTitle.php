<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * An artist and title found together in one text.
 *
 * Either is null when the text does not give it. They are not cleaned up yet, so the title can still hold
 * featured artists and version labels.
 */
final readonly class ArtistTitle
{
    public function __construct(
        public ?string $artist,
        public ?string $title,
    ) {}
}
