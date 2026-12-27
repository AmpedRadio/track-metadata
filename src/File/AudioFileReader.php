<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\File;

use Mavrck\MusicianProfiler\Exception\UnreadableFile;
use Mavrck\MusicianProfiler\Exception\UnsupportedFormat;

interface AudioFileReader
{
    /**
     * @throws UnreadableFile when the file is missing, damaged or not audio
     * @throws UnsupportedFormat when the file is a format this package does not handle
     */
    public function read(string $path, bool $withArtwork = false): AudioFile;
}
