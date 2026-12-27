<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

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
