<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;

/**
 * A source that can also say which record label put an album out.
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
