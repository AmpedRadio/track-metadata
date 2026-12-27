<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Http;

interface TimerInterface
{
    public function now(): float;

    public function wait(float $seconds): void;
}
