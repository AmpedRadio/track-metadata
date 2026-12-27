<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

final readonly class Classification
{
    public function __construct(
        public ContentType $type,
        public ?string $reason = null,
    ) {}
}
