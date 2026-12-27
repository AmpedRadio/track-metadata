<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

/**
 * A short piece of a song, as a small audio file of its own.
 */
final readonly class AudioClip
{
    /**
     * @param string $filename Made up, so that the real one is not given away. Its extension fits the format.
     */
    public function __construct(
        public string $filename,
        public string $content,
    ) {}
}
