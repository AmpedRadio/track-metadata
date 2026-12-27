<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Download;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use AmpedRadio\TrackMetadata\Download\HttpFileDownloader;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\DownloadFailedException;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

final class HttpFileDownloaderTest extends TestCase
{
    private const string URL = 'https://cdn.example.com/a.mp3';

    private string $path;

    private MockHandler $responses;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/' . uniqid('download-', true);
        $this->responses = new MockHandler();
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
    }

    #[Test]
    public function it_saves_the_file(): void
    {
        $this->responses->append(new Response(200, [], 'audio'));
        $this->download();

        self::assertStringEqualsFile($this->path, 'audio');
    }

    #[Test]
    public function it_follows_a_redirect_to_an_allowed_host(): void
    {
        $this->responses->append(new Response(302, ['Location' => '/b.mp3'], 'moved'), new Response(200, [], 'audio'));
        $this->download();

        self::assertSame('https://cdn.example.com/b.mp3', (string) $this->responses->getLastRequest()?->getUri());
        self::assertStringEqualsFile($this->path, 'audio');
    }

    #[Test]
    public function it_refuses_redirects_to_other_hosts_and_to_insecure_urls(): void
    {
        foreach (['http://169.254.169.254/', '//evil.test/a.mp3', 'http://cdn.example.com/a.mp3', 'file:///etc/passwd'] as $location) {
            $this->responses->reset();
            $this->responses->append(new Response(302, ['Location' => $location]), new Response(200, [], 'secret'));

            $this->assertFails(UrlNotAllowedException::class);
            self::assertCount(1, $this->responses, "The redirect to {$location} was followed.");
        }
    }

    #[Test]
    public function it_stops_after_too_many_redirects(): void
    {
        $this->responses->append(...array_fill(0, 9, new Response(302, ['Location' => '/again'])));

        $this->assertFails(DownloadFailedException::class, 'too many times');
        self::assertCount(5, $this->responses);
    }

    #[Test]
    public function it_refuses_large_files_whether_or_not_the_server_admits_it(): void
    {
        $this->responses->append(new Response(200, ['Content-Length' => '101'], ''));
        $this->assertFails(DownloadFailedException::class, 'larger than');

        $this->responses->append(new Response(200, [], Utils::streamFor(str_repeat('a', 101))));
        $this->assertFails(DownloadFailedException::class, 'larger than');

        $this->responses->append(new Response(200, [], str_repeat('a', 100)));
        $this->download();
    }

    #[Test]
    public function it_reports_errors(): void
    {
        $this->responses->append(new Response(404));
        $this->assertFails(DownloadFailedException::class, 'status 404');

        $this->responses->append(new ConnectException('No route', new Request('GET', self::URL)));
        $this->assertFails(DownloadFailedException::class, 'No route');
    }

    private function download(): void
    {
        $client = new Client(['handler' => HandlerStack::create($this->responses)]);

        new HttpFileDownloader(new UrlPolicy(['cdn.example.com']), 100, 5.0, 'test', $client)->download(self::URL, $this->path);
    }

    /**
     * @param class-string<Throwable> $type
     */
    private function assertFails(string $type, string $message = ''): void
    {
        try {
            $this->download();
        } catch (Throwable $exception) {
            self::assertInstanceOf($type, $exception);
            self::assertStringContainsString($message, $exception->getMessage());

            return;
        }

        self::fail("Expected {$type}.");
    }
}
