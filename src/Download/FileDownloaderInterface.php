<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Download;

use Mavrck\MusicianProfiler\Exception\DownloadFailedException;
use Mavrck\MusicianProfiler\Exception\UrlNotAllowedException;

interface FileDownloaderInterface
{
    /**
     * @param string $path The local file to write to.
     *
     * @throws UrlNotAllowedException
     * @throws DownloadFailedException
     */
    public function download(string $url, string $path): void;
}
