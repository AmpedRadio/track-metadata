<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * An artist or title that was split into its parts.
 *
 * For "Smooth (feat. Rob Thomas) [Live]", the name is "Smooth", the featured artist is "Rob Thomas", and the
 * version is "Live". Artists have no versions.
 */
final readonly class ParsedName
{
    /**
     * @param list<string> $featuredArtists
     * @param list<TrackVersion> $versions
     */
    public function __construct(
        public string $name,
        public array $featuredArtists = [],
        public array $versions = [],
    ) {}
}
