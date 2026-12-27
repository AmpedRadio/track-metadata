<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

/**
 * The address of a picture of an artist.
 *
 * Only the address is returned, and nothing is downloaded. Check the terms of the source before you show it,
 * because it may have to be credited.
 */
final readonly class ArtistImage
{
    /**
     * @param string $source The source that supplied the image, which may need to be credited.
     */
    public function __construct(
        public ArtistImageType $type,
        public string $url,
        public string $source,
    ) {}
}
