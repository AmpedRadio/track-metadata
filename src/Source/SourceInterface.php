<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;

/**
 * An online service that can search for a track.
 *
 * Implement this to add your own service, and put it in the `sources` setting next to the built-in ones:
 *
 *     new ProfilerConfig(sources: [SourceType::Itunes, new MySource()]);
 *
 * A source only reports what it found. Rating, choosing and combining is done by TrackLookup. A source can
 * also implement ArtworkSourceInterface, ArtistImageSourceInterface or LabelSourceInterface.
 */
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
