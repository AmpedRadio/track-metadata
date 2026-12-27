<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

final readonly class EmbeddedArtwork
{
    public function __construct(
        public string $mimeType,
        public string $data,
    ) {}
}
