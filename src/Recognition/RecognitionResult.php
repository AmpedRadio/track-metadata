<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Recognition;

use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\TrackProfile;

/**
 * What a file sounds like, next to what it says it is.
 *
 * `track` is always safe to show and to look up. Names in a file are only replaced when some were missing. When
 * the sound disagrees, look at `heard` to see what it was.
 */
final readonly class RecognitionResult
{
    /**
     * @param TrackProfile $track The profile, with missing names filled in.
     * @param TrackCandidate|null $heard The song that was recognized, also when it was not used.
     * @param string|null $problem Why the service could not answer.
     */
    public function __construct(
        public RecognitionStatus $status,
        public TrackProfile $track,
        public ?TrackCandidate $heard = null,
        public ?string $problem = null,
    ) {}
}
