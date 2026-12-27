<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Recognition;

/**
 * How the sound of a file compares to what the file says it is.
 */
enum RecognitionStatus: string
{
    /** The sound is the song that the file names. */
    case Confirmed = 'confirmed';

    /** The file had no artist or no title, and what was heard is used. */
    case Named = 'named';

    /** The sound is another song or version than the file names. The file's names are kept, and a person should check. */
    case Conflict = 'conflict';

    /** The service does not know the song. That is common for local artists, and does not mean the names are wrong. */
    case Unknown = 'unknown';

    /** The service could not answer. Trying again later may help. */
    case Unavailable = 'unavailable';

    /** The file is not a song, so nothing was sent. */
    case Skipped = 'skipped';
}
