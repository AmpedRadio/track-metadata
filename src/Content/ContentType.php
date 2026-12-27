<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Content;

/**
 * What kind of audio something is.
 *
 * Only NotSong stops a lookup. Unknown is common, because most files and texts do not say what they are,
 * and is looked up as normal.
 */
enum ContentType: string
{
    case Song = 'song';

    /** Station audio, such as an ad, jingle, promo or station ID. */
    case NotSong = 'not-song';

    /** Nothing said what it is. */
    case Unknown = 'unknown';
}
