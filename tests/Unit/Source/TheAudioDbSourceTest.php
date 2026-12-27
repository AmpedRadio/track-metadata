<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Source;

use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\TheAudioDbSource;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Tests\ArrayCache;
use AmpedRadio\TrackMetadata\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Tests\FakeTimer;
use AmpedRadio\TrackMetadata\TrackProfiler;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TheAudioDbSourceTest extends TestCase
{
    private const array ARTIST = ['artists' => [[
        'strArtistThumb' => 'https://example.com/photo.jpg',
        'strArtistLogo' => 'https://example.com/logo.png',
        'strArtistFanart' => 'https://example.com/1.jpg',
        'strArtistFanart2' => 'https://example.com/2.jpg',
        'strArtistFanart3' => '',
        'strArtistFanart4' => null,
    ]]];

    #[Test]
    public function it_finds_pictures_of_the_artist(): void
    {
        $http = new FakeHttpClient(['theaudiodb.com' => [self::ARTIST]]);

        self::assertEquals([
            new ArtistImage(ArtistImageType::Photo, 'https://example.com/photo.jpg', 'theaudiodb'),
            new ArtistImage(ArtistImageType::Logo, 'https://example.com/logo.png', 'theaudiodb'),
            new ArtistImage(ArtistImageType::Background, 'https://example.com/1.jpg', 'theaudiodb'),
            new ArtistImage(ArtistImageType::Background, 'https://example.com/2.jpg', 'theaudiodb'),
        ], $this->source($http)->artistImages('mbid'));
        self::assertSame(['https://www.theaudiodb.com/api/v1/json/my secret/artist-mb.php?i=mbid'], $http->urls());
    }

    #[Test]
    public function it_has_no_pictures_of_an_unknown_artist(): void
    {
        self::assertSame([], $this->source(new FakeHttpClient(['theaudiodb.com' => [['artists' => null]]]))->artistImages('mbid'));
    }

    #[Test]
    public function it_reports_a_key_that_is_not_accepted(): void
    {
        $this->expectException(SourceUnavailableException::class);
        $this->expectExceptionMessageIsOrContains('did not accept the key');

        $this->source(new FakeHttpClient(['theaudiodb.com' => [new Response(404)]]))->artistImages('mbid');
    }

    #[Test]
    public function it_never_reveals_the_key(): void
    {
        $url = 'https://www.theaudiodb.com/api/v1/json/my%20secret/artist-mb.php';
        $request = new Request('GET', $url);
        $failures = [
            new ConnectException("Timed out for {$url}", $request),
            new ConnectException('Timed out for ' . rawurldecode($url), $request),
            new RuntimeException("Not an HTTP client exception, for {$url}"),
            new Response(500),
            new Response(200, [], 'x'),
        ];

        foreach ($failures as $failure) {
            try {
                $this->source(new FakeHttpClient(['theaudiodb.com' => [$failure]]))->artistImages('mbid');
                self::fail('Expected a failure.');
            } catch (SourceUnavailableException $exception) {
                self::assertStringNotContainsString('secret', (string) $exception);
            }
        }
    }

    #[Test]
    public function it_leaves_out_pictures_with_unsafe_addresses(): void
    {
        $http = new FakeHttpClient(['theaudiodb.com' => [['artists' => [[
            'strArtistThumb' => 'javascript:alert(1)',
            'strArtistLogo' => 'https://example.com/logo.png',
        ]]]]]);

        self::assertSame(['https://example.com/logo.png'], array_column($this->source($http)->artistImages('mbid'), 'url'));
    }

    #[Test]
    public function it_is_only_used_with_a_key(): void
    {
        foreach ([null, ''] as $key) {
            $http = new FakeHttpClient([]);
            $config = new ProfilerConfig(sources: [$this->songSource()], theAudioDbKey: $key);
            $profiler = new TrackProfiler($config, httpClient: $http);

            self::assertSame([], $profiler->lookUp($profiler->fromText('Artist', 'Song'))->artistImages);
            self::assertSame([], $http->requests);
        }
    }

    #[Test]
    public function it_adds_pictures_to_a_lookup_and_remembers_them(): void
    {
        $http = new FakeHttpClient(['theaudiodb.com' => [self::ARTIST]]);
        $config = new ProfilerConfig(sources: [$this->songSource()], theAudioDbKey: 'key');
        $profiler = new TrackProfiler($config, httpClient: $http, cache: new ArrayCache());
        $track = $profiler->fromText('Artist', 'Song');
        $result = $profiler->lookUp($track);

        self::assertCount(4, $result->artistImages);
        self::assertSame([], $result->artwork);
        self::assertEquals($result, $profiler->lookUp($track));
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_does_not_spoil_a_lookup_when_unavailable(): void
    {
        $http = new FakeHttpClient(['theaudiodb.com' => [new Response(500)]]);
        $config = new ProfilerConfig(sources: [$this->songSource()], theAudioDbKey: 'key');
        $profiler = new TrackProfiler($config, httpClient: $http);
        $result = $profiler->lookUp($profiler->fromText('Artist', 'Song'));

        self::assertCount(1, $result->matches);
        self::assertSame(['theaudiodb'], array_keys($result->problems));
    }

    private function songSource(): SourceInterface
    {
        $candidate = new TrackCandidate('songs', '1', 'Artist', 'Song', artistId: 'mbid');
        $source = self::createStub(SourceInterface::class);
        $source->method('name')->willReturn('songs');
        $source->method('search')->willReturn([$candidate]);
        $source->method('complete')->willReturn($candidate);

        return $source;
    }

    private function source(FakeHttpClient $http): TheAudioDbSource
    {
        return new TheAudioDbSource(new JsonClient($http, 'test', 0, new FakeTimer()), 'my secret');
    }
}
