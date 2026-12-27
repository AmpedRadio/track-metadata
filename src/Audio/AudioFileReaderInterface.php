<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Audio;

use Mavrck\MusicianProfiler\Exception\UnreadableFileException;
use Mavrck\MusicianProfiler\Exception\UnsupportedFormatException;

interface AudioFileReaderInterface
{
    /**
     * @throws UnreadableFileException when the file is missing, damaged or not audio
     * @throws UnsupportedFormatException when the file is a format this package does not handle
     */
    public function read(string $path, bool $withArtwork = false): AudioFile;
}
