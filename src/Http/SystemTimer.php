<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

final readonly class SystemTimer implements TimerInterface
{
    public function now(): float
    {
        return microtime(true);
    }

    public function wait(float $seconds): void
    {
        usleep((int) ceil(max(0.0, $seconds) * 1_000_000));
    }
}
