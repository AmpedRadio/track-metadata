<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * A version label found in a title.
 *
 * The type is what it means, and the label is how it was written. "2011 Remaster" and "Remastered" are both
 * of the type Remaster.
 */
final readonly class TrackVersion
{
    public function __construct(
        public VersionType $type,
        public string $label,
    ) {}
}
