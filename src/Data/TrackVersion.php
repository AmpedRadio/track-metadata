<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Data;

use Mavrck\MusicianProfiler\Enums\VersionType;

final readonly class TrackVersion
{
    public function __construct(
        public VersionType $type,
        public string $label,
    ) {}
}
