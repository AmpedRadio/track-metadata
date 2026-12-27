<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

final readonly class ArtworkLink
{
    /**
     * @param int|null $size Width and height in pixels, when known.
     * @param string $source The source that supplied the artwork.
     */
    public function __construct(
        public string $url,
        public ?int $size,
        public string $source,
    ) {}
}
