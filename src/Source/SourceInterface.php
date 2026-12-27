<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;

interface SourceInterface
{
    /**
     * A short, unique name, used to say where a value came from.
     */
    public function name(): string;

    /**
     * Finds recordings that might be the track. They do not need to be ranked.
     *
     * @return list<TrackCandidate>
     *
     * @throws SourceUnavailableException
     */
    public function search(TrackQuery $query): array;

    /**
     * Adds whatever takes another request. Only called for the best match.
     *
     * @throws SourceUnavailableException
     */
    public function complete(TrackCandidate $candidate): TrackCandidate;
}
