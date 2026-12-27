<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

/**
 * The sources that come with this package and need no key.
 *
 * Use these in the `sources` setting to choose services and their order. TheAudioDB is not listed, because it
 * is added by setting its key.
 */
enum SourceType: string
{
    case Itunes = 'itunes';
    case MusicBrainz = 'musicbrainz';

    /** Only has artwork, and needs MusicBrainz to find the album. */
    case CoverArtArchive = 'cover-art-archive';
}
