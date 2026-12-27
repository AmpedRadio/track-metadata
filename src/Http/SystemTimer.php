<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

use Override;

/**
 * Uses the real clock, and really waits.
 */
final readonly class SystemTimer implements TimerInterface
{
    #[Override]
    public function now(): float
    {
        return microtime(true);
    }

    #[Override]
    public function wait(float $seconds): void
    {
        usleep((int) ceil(max(0.0, $seconds) * 1_000_000));
    }
}
