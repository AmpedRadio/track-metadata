<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Data;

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
