<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

/**
 * What a file says about itself, before any cleanup.
 *
 * The tags are grouped by type, because one file can hold several kinds that disagree. For example,
 * `$file->tags['id3v2']['title']` is a list of titles. TagResolver picks the best value from them.
 *
 * `hasArtwork` is always filled in. The image data itself is only kept when it was asked for, because it
 * can take a lot of memory.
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
