<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests;

use AmpedRadio\TrackMetadata\Http\TimerInterface;

final class FakeTimer implements TimerInterface
{
    /** @var list<float> */
    public array $waits = [];

    private float $time = 1_000_000.0;

    public function now(): float
    {
        return $this->time;
    }

    public function wait(float $seconds): void
    {
        $this->waits[] = $seconds;
        $this->time += $seconds;
    }
}
