<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;

/**
 * A source that can also say which record label put an album out.
 *
 * Implement it next to SourceInterface. It is only used when `includeLabel` is on, the track has no label yet,
 * and the source supplied the matched album.
 */
interface LabelSourceInterface
{
    /**
     * @param string $releaseId The MusicBrainz ID of one edition of an album.
     *
     * @throws SourceUnavailableException
     */
    public function label(string $releaseId): ?string;
}
