<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Lookup;

use AmpedRadio\TrackMetadata\Source\TrackCandidate;

/**
 * A recording that a source suggested, and how well it fits the track.
 */
final readonly class TrackMatch
{
    /**
     * @param float $confidence From 0 (nothing alike) to 1 (certain).
     */
    public function __construct(
        public TrackCandidate $candidate,
        public float $confidence,
    ) {}
}
