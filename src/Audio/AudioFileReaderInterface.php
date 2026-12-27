<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UnsupportedFormatException;

interface AudioFileReaderInterface
{
    /**
     * @throws UnreadableFileException when the file is missing, damaged or not audio
     * @throws UnsupportedFormatException when the file is a format this package does not handle
     */
    public function read(string $path, bool $withArtwork = false): AudioFile;
}
