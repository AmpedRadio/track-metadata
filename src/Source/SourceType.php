<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

/**
 * The sources that come with this package.
 */
enum SourceType: string
{
    case Itunes = 'itunes';
    case MusicBrainz = 'musicbrainz';

    /** Only has artwork, and needs MusicBrainz to find the album. */
    case CoverArtArchive = 'cover-art-archive';
}
