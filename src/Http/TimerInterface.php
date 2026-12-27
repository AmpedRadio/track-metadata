<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

/**
 * Tells the time and waits.
 *
 * This is separate from JsonClient so that tests can check pacing and retries without waiting.
 */
interface TimerInterface
{
    /**
     * The time in seconds since 1970, with fractions.
     */
    public function now(): float;

    /**
     * Pauses for a number of seconds, which can be a fraction.
     */
    public function wait(float $seconds): void;
}
