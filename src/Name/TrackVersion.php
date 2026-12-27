<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

final readonly class TrackVersion
{
    public function __construct(
        public VersionType $type,
        public string $label,
    ) {}
}
