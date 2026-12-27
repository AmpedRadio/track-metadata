<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Link;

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
