<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Download;

use AmpedRadio\TrackMetadata\Exception\DownloadFailedException;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;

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
