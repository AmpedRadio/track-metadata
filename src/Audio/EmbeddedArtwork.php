<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

/**
 * A picture stored inside an audio file.
 *
 * Only returned when `includeEmbeddedArtwork` is on. The data comes from the file unchecked, so make sure
 * that it really is an image before you save or show it.
 */
final readonly class EmbeddedArtwork
{
    public function __construct(
        public string $mimeType,
        public string $data,
    ) {}
}
