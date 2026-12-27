<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Download;

use AmpedRadio\TrackMetadata\Exception\DownloadFailedException;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Utils;
use Override;
use Psr\Http\Message\ResponseInterface;

/**
 * Downloads files over HTTP, with limits that keep a server safe.
 *
 * - UrlPolicy checks the URL and every redirect before it is fetched.
 * - The size limit applies to what the server announces, and again to what it really sends.
 * - The time limit covers the whole download, including redirects.
 *
 * A failed download can leave part of the file behind, so the caller must delete it. TrackProfiler does.
 */
final readonly class HttpFileDownloader implements FileDownloaderInterface
{
    private const int MAX_REDIRECTS = 3;

    /**
     * @param int $maxSize In bytes.
     * @param float $maxTime In seconds, for the whole download including redirects.
     */
    public function __construct(
        private UrlPolicy $policy,
        private int $maxSize,
        private float $maxTime,
        private string $userAgent,
        private ClientInterface $client = new Client(),
    ) {}

    #[Override]
    public function download(string $url, string $path): void
    {
        $uri = $this->policy->check($url);
        $deadline = microtime(true) + $this->maxTime;

        // Redirects are followed by hand, so that every step is checked.
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $response = $this->fetch($uri->toString(), $path, $deadline);
            $status = $response->getStatusCode();

            if ($status === 200) {
                return;
            }

            if (! in_array($status, [301, 302, 303, 307, 308], true) || ! $response->hasHeader('Location')) {
                throw new DownloadFailedException("The server answered with status {$status}.");
            }

            $uri = $this->policy->check($response->getHeaderLine('Location'), $uri);
        }

        throw new DownloadFailedException('The URL redirected too many times.');
    }

    private function fetch(string $url, string $path, float $deadline): ResponseInterface
    {
        $remaining = $deadline - microtime(true);

        if ($remaining <= 0) {
            throw new DownloadFailedException("The download took longer than {$this->maxTime} seconds.");
        }

        $sink = new SizeLimitedStream(Utils::streamFor(Utils::tryFopen($path, 'wb')), $this->maxSize);

        try {
            return $this->client->request('GET', $url, [
                'allow_redirects' => false,
                'connect_timeout' => min(5.0, $remaining),
                'decode_content' => false,
                'headers' => ['User-Agent' => $this->userAgent],
                'http_errors' => false,
                'on_headers' => $this->checkAnnouncedSize(...),
                'sink' => $sink,
                'timeout' => $remaining,
            ]);
        } catch (GuzzleException $exception) {
            // Guzzle wraps our own exceptions when they are thrown during a transfer.
            for ($cause = $exception->getPrevious(); $cause !== null; $cause = $cause->getPrevious()) {
                if ($cause instanceof DownloadFailedException) {
                    throw $cause;
                }
            }

            throw new DownloadFailedException("The file could not be downloaded: {$exception->getMessage()}", previous: $exception);
        } finally {
            $sink->close();
        }
    }

    private function checkAnnouncedSize(ResponseInterface $response): void
    {
        if ((int) $response->getHeaderLine('Content-Length') > $this->maxSize) {
            throw new DownloadFailedException("The file is larger than the limit of {$this->maxSize} bytes.");
        }
    }
}
