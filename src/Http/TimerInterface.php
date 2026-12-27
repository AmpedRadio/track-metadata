<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

interface TimerInterface
{
    public function now(): float;

    public function wait(float $seconds): void;
}
