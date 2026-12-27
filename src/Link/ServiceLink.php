<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

/**
 * The address of a track on a music service.
 *
 * The source can differ from the service. For example, MusicBrainz supplies links to Spotify.
 */
final readonly class ServiceLink
{
    /**
     * @param string $source The source that supplied the link.
     */
    public function __construct(
        public Service $service,
        public string $url,
        public string $source,
    ) {}
}
