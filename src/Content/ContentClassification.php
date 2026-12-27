<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Content;

final readonly class ContentClassification
{
    public function __construct(
        public ContentType $type,
        public ?string $reason = null,
    ) {}
}
