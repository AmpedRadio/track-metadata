<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Data;

use Mavrck\MusicianProfiler\Enums\AudioFormat;

/**
 * What a file says about itself, before any cleanup.
 */
final readonly class AudioFile
{
    /**
     * @param float|null $duration In seconds, or null when the file does not reveal it.
     * @param array<string, array<string, list<string>>> $tags Values by tag type, then by tag name.
     * @param list<EmbeddedArtwork> $artwork Empty unless artwork data was requested.
     */
    public function __construct(
        public AudioFormat $format,
        public ?float $duration,
        public array $tags = [],
        public bool $hasArtwork = false,
        public array $artwork = [],
    ) {}
}
