<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Contracts;

use Mavrck\MusicianProfiler\Data\AudioFile;
use Mavrck\MusicianProfiler\Exceptions\UnreadableFileException;
use Mavrck\MusicianProfiler\Exceptions\UnsupportedFormatException;

interface AudioFileReader
{
    /**
     * @throws UnreadableFileException when the file is missing, damaged or not audio
     * @throws UnsupportedFormatException when the file is a format this package does not handle
     */
    public function read(string $path, bool $withArtwork = false): AudioFile;
}
