<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Tests\Unit\Source;

use Mavrck\MusicianProfiler\Http\JsonClient;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\Source\ItunesSource;
use Mavrck\MusicianProfiler\Source\TrackQuery;
use Mavrck\MusicianProfiler\Tests\FakeHttpClient;
use Mavrck\MusicianProfiler\Tests\FakeTimer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ItunesSourceTest extends TestCase
{
    #[Test]
    public function it_reads_a_song(): void
    {
        $http = new FakeHttpClient(['itunes.apple.com' => [['results' => [
            [
                'trackId' => 123,
                'artistName' => 'Test Artist',
                'trackName' => 'Test Song',
                'collectionName' => 'Test Song - Single',
                'trackTimeMillis' => 180500,
                'releaseDate' => '1999-06-15T07:00:00Z',
                'primaryGenreName' => 'Rock',
                'trackViewUrl' => 'https://music.apple.com/ca/album/test/1?i=123&uo=4',
                'artworkUrl100' => 'https://example.com/a/100x100bb.jpg',
            ],
            ['trackId' => 124],
        ]]]]);

        $songs = new ItunesSource(new JsonClient($http, 'test', 0, new FakeTimer()))->search(new TrackQuery('Test Artist', 'Test Song', country: 'CA'));

        self::assertStringContainsString('term=Test Artist Test Song', $http->urls()[0]);
        self::assertStringContainsString('country=CA', $http->urls()[0]);
        self::assertCount(1, $songs);
        self::assertSame('123', $songs[0]->id);
        self::assertSame('Test Song', $songs[0]->album);
        self::assertSame(180.5, $songs[0]->duration);
        self::assertSame(1999, $songs[0]->year);
        self::assertSame(Service::AppleMusic, $songs[0]->links[0]->service);
        self::assertSame('https://music.apple.com/ca/album/test/1?i=123', $songs[0]->links[0]->url);
        self::assertSame(['https://example.com/a/600x600bb.jpg', 'https://example.com/a/100x100bb.jpg'], array_column($songs[0]->artwork, 'url'));
        self::assertSame([600, 100], array_column($songs[0]->artwork, 'size'));
    }
}
