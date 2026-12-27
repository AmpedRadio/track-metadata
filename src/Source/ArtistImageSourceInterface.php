<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Link\ArtistImage;

/**
 * A source that cannot search, but has pictures of artists that another source found.
 *
 * It is asked about one artist after a match, and needs a source that supplies MusicBrainz artist IDs, such
 * as MusicBrainzSource. Add your own through the `sources` setting.
 */
interface ArtistImageSourceInterface
{
    /**
     * A short, unique name, used to say where a value came from.
     */
    public function name(): string;

    /**
     * @param string $artistId The artist's MusicBrainz ID.
     *
     * @return list<ArtistImage>
     *
     * @throws SourceUnavailableException
     */
    public function artistImages(string $artistId): array;
}
