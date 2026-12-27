<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UnsupportedFormatException;

/**
 * Reads the tags, format and duration of a local audio file.
 *
 * Implement this to replace getID3 with another library, and pass it to TrackProfiler as `reader`.
 * A reader reports what the file says and does not clean it up. It must not change the file.
 */
interface AudioFileReaderInterface
{
    /**
     * @throws UnreadableFileException when the file is missing, damaged or not audio
     * @throws UnsupportedFormatException when the file is a format this package does not handle
     */
    public function read(string $path, bool $withArtwork = false): AudioFile;
}
