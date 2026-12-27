<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Content;

/**
 * Whether something is a song, and what that is based on.
 *
 * The reason names the tag or phrase that decided it, such as "cart category: JINGLE". It is null when
 * the type is unknown.
 */
final readonly class ContentClassification
{
    public function __construct(
        public ContentType $type,
        public ?string $reason = null,
    ) {}
}
