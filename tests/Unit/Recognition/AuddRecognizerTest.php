<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Recognition;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Recognition\AuddRecognizer;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Tests\FakeTimer;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AuddRecognizerTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../fixtures/tone.mp3';

    #[Test]
    public function it_sends_the_sound_without_the_name_of_the_file(): void
    {
        $http = new FakeHttpClient(['api.audd.io' => [$this->answer('Song')]]);
        $this->recognize($http);
        $request = $http->requests[0];
        $body = (string) $request->getBody();

        self::assertSame(['POST', 'https://api.audd.io/'], [$request->getMethod(), (string) $request->getUri()]);
        self::assertStringStartsWith('multipart/form-data; boundary=', $request->getHeaderLine('Content-Type'));
        self::assertStringContainsString('filename="clip.mp3"', $body);
        self::assertStringContainsString((string) file_get_contents(self::FIXTURE), $body);
        self::assertMatchesRegularExpression('/name="market"\r\n(?:[\w-]+: .*\r\n)*\r\nca\r\n/', $body);
        self::assertStringNotContainsString('tone', $body);
    }

    #[Test]
    public function it_reads_a_song(): void
    {
        $song = $this->recognize(new FakeHttpClient(['api.audd.io' => [$this->answer('Song')]]));

        self::assertSame(['audd', 'https://lis.tn/song', 'Artist', 'Song', 'Album'], [$song?->source, $song?->id, $song?->artist, $song?->title, $song?->album]);
        self::assertSame(200.5, $song?->duration);
        self::assertSame('Pop', $song->genre);
        self::assertSame(['USABC9912345'], $song->isrcs);
        self::assertNull($song->note);
        self::assertSame([
            'https://open.spotify.com/track/1',
            'https://music.apple.com/us/album/song/1?i=2',
            'https://www.deezer.com/track/3',
        ], array_column($song->links, 'url'));
        self::assertSame(['https://example.com/a/600x600bb.jpeg'], array_column($song->artwork, 'url'));
    }

    /**
     * AudD really does this, and the ISRC is then for the other version.
     */
    #[Test]
    public function it_ignores_services_that_describe_another_version(): void
    {
        $song = $this->recognize(new FakeHttpClient(['api.audd.io' => [$this->answer('Song (Alternative Single Version)')]]));

        self::assertSame('Song', $song?->title);
        self::assertSame([[], [], [], null], [$song->isrcs, $song->links, $song->artwork, $song->duration]);
    }

    #[Test]
    #[TestWith(['Song (Live)', 'Live'])]
    #[TestWith(['Song - Radio Edit', 'Radio Edit'])]
    public function it_notes_a_version_that_only_the_services_mention(string $title, string $note): void
    {
        $song = $this->recognize(new FakeHttpClient(['api.audd.io' => [$this->answer($title)]]));

        self::assertSame($note, $song?->note);
        self::assertSame(['USABC9912345'], $song->isrcs);
    }

    #[Test]
    #[TestWith([null])]
    #[TestWith([[]])]
    public function it_returns_nothing_for_an_unknown_song(mixed $result): void
    {
        self::assertNull($this->recognize(new FakeHttpClient(['api.audd.io' => [['status' => 'success', 'result' => $result]]])));
    }

    #[Test]
    public function it_sends_everything_again_when_the_service_is_busy(): void
    {
        $http = new FakeHttpClient(['api.audd.io' => [new Response(503), $this->answer('Song')]]);

        self::assertNotNull($this->recognize($http, maxWait: 5.0));
        self::assertSame((string) $http->requests[0]->getBody(), (string) $http->requests[1]->getBody());
    }

    #[Test]
    public function it_reports_failures_without_the_token(): void
    {
        $failures = [
            ['status' => 'error', 'error' => ['error_code' => 900, 'error_message' => 'Bad token: my-token'], 'request_params' => ['api_token' => 'my-token']],
            new ConnectException('Failed to send my-token', new Request('POST', 'https://api.audd.io/')),
            ['unexpected' => true],
        ];

        foreach ($failures as $failure) {
            try {
                $this->recognize(new FakeHttpClient(['api.audd.io' => [$failure]]));
                self::fail('Expected a failure.');
            } catch (SourceUnavailableException $exception) {
                self::assertStringNotContainsString('my-token', (string) $exception);
            }
        }
    }

    private function recognize(FakeHttpClient $http, float $maxWait = 0.0): ?TrackCandidate
    {
        return new AuddRecognizer(new JsonClient($http, 'test', $maxWait, new FakeTimer()), 'my-token')
            ->recognize(self::FIXTURE, new AudioFile(AudioFormat::Mp3, 0.2), 'CA');
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(string $serviceTitle): array
    {
        return ['status' => 'success', 'result' => [
            'artist' => 'Artist',
            'title' => 'Song',
            'album' => 'Album',
            'release_date' => '2014-11-10',
            'song_link' => 'https://lis.tn/song',
            'apple_music' => [
                'name' => $serviceTitle,
                'isrc' => 'USABC9912345',
                'durationInMillis' => 200500,
                'genreNames' => ['Pop', 'Music'],
                'url' => 'https://music.apple.com/us/album/song/1?app=music&at=abc&i=2',
                'artwork' => ['url' => 'https://example.com/a/{w}x{h}bb.jpeg'],
            ],
            'spotify' => [
                'name' => $serviceTitle,
                'external_ids' => ['isrc' => 'USABC9912345'],
                'external_urls' => ['spotify' => 'https://open.spotify.com/track/1'],
            ],
            'deezer' => ['title' => $serviceTitle, 'link' => 'https://www.deezer.com/track/3'],
        ]];
    }
}
