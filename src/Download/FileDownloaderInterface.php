<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Download;

use AmpedRadio\TrackMetadata\Exception\DownloadFailedException;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;

/**
 * Fetches a file from a URL and saves it locally.
 *
 * Implement this to fetch files your own way, such as from private storage, and pass it to TrackProfiler
 * as `downloader`. Your version is then responsible for deciding which URLs are safe. The `allowedHosts`,
 * `maxFileSize` and `maxDownloadTime` settings only apply to HttpFileDownloader.
 */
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
