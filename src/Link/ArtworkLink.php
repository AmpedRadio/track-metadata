<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

/**
 * The address of an album cover.
 *
 * Only the address is returned, and nothing is downloaded. The same cover can be listed in several sizes.
 * Check the terms of the source before you show it, because covers belong to their copyright holders.
 */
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
