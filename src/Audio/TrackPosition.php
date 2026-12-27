<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

/**
 * Where a track sits on its album, such as 3 of 12.
 */
final readonly class TrackPosition
{
    public function __construct(
        public ?int $number,
        public ?int $total,
    ) {}
}
