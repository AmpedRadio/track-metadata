<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

/**
 * What LargeWavReader found in a large WAV file.
 */
final readonly class LargeWav
{
    /**
     * @param string $header A small, ordinary WAV file with the same tags and format, but without the sound.
     * @param float|null $duration In seconds, or null when the file does not reveal it.
     */
    public function __construct(
        public string $header,
        public ?float $duration,
    ) {}
}
