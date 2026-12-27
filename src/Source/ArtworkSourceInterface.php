<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;

/**
 * A source that cannot search, but has artwork for albums that another source found.
 */
interface ArtworkSourceInterface
{
    /**
     * A short, unique name, used to say where a value came from.
     */
    public function name(): string;

    /**
     * @param string $releaseGroupId A MusicBrainz release group, which is an album in all its editions.
     *
     * @return list<ArtworkLink> The suggested one first.
     *
     * @throws SourceUnavailableException
     */
    public function artwork(string $releaseGroupId): array;
}
