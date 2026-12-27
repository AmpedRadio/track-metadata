<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Data;

use Mavrck\MusicianProfiler\Enums\ContentType;

final readonly class ContentClassification
{
    public function __construct(
        public ContentType $type,
        public ?string $reason = null,
    ) {}
}
