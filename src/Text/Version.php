<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Text;

final readonly class Version
{
    public function __construct(
        public VersionType $type,
        public string $label,
    ) {}
}
