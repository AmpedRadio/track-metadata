<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Tests\Unit\Source;

use GuzzleHttp\Psr7\Response;
use Mavrck\MusicianProfiler\Http\JsonClient;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\Name\VersionType;
use Mavrck\MusicianProfiler\Source\MusicBrainzSource;
use Mavrck\MusicianProfiler\Source\TrackCandidate;
use Mavrck\MusicianProfiler\Source\TrackQuery;
use Mavrck\MusicianProfiler\Tests\FakeHttpClient;
use Mavrck\MusicianProfiler\Tests\FakeTimer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MusicBrainzSourceTest extends TestCase
{
    private const array RECORDING = [
        'id' => 'abc',
        'title' => 'Test Song',
        'length' => 180500,
        'disambiguation' => 'live, 1999: Test Hall',
        'first-release-date' => '1999-06-15',
        'isrcs' => ['USABC9912345'],
        'artist-credit' => [['name' => 'First', 'joinphrase' => ' feat. '], ['name' => 'Second', 'joinphrase' => '']],
        'releases' => [
            ['title' => 'Greatest Hits', 'date' => '1998', 'release-group' => ['primary-type' => 'Album', 'secondary-types' => ['Compilation']]],
            ['title' => 'Later Album', 'date' => '2005', 'release-group' => ['primary-type' => 'Album']],
            ['title' => 'First Album', 'date' => '1999', 'release-group' => ['primary-type' => 'Album']],
            ['title' => 'The Single', 'date' => '1997', 'release-group' => ['primary-type' => 'Single']],
        ],
    ];

    #[Test]
    public function it_reads_a_recording(): void
    {
        $found = $this->source(new FakeHttpClient(['recording' => [['recordings' => [self::RECORDING, ['id' => 'broken']]]]]))
            ->search(new TrackQuery('First', 'Test Song'));

        self::assertCount(1, $found);
        self::assertSame('First feat. Second', $found[0]->artist);
        self::assertSame('First Album', $found[0]->album);
        self::assertTrue($found[0]->isOriginalAlbum);
        self::assertSame('live, 1999: Test Hall', $found[0]->note);
        self::assertSame(180.5, $found[0]->duration);
        self::assertSame(1999, $found[0]->year);
        self::assertSame(['USABC9912345'], $found[0]->isrcs);
        self::assertSame(4, $found[0]->releaseCount);
    }

    #[Test]
    public function it_does_not_call_a_much_later_album_the_original(): void
    {
        $recording = ['first-release-date' => '1968', 'releases' => [
            ['title' => 'Reissue', 'date' => '2006', 'release-group' => ['primary-type' => 'Album']],
        ]] + self::RECORDING;
        $found = $this->source(new FakeHttpClient(['recording' => [['recordings' => [$recording]]]]))->search(new TrackQuery('First', 'Test Song'));

        self::assertSame('Reissue', $found[0]->album);
        self::assertFalse($found[0]->isOriginalAlbum);
    }

    #[Test]
    public function it_leaves_out_versions_nobody_asked_for(): void
    {
        $http = new FakeHttpClient(['recording' => [[], []]]);
        $source = $this->source($http);

        $source->search(new TrackQuery('The "Best"', 'Song'));
        $source->search(new TrackQuery('Artist', 'Song', versions: [VersionType::Live]));

        self::assertStringContainsString('recording:"Song" AND artist:"The \"Best\"" AND video:false NOT comment:(live OR karaoke OR mix OR demo)', $http->urls()[0]);
        self::assertStringContainsString('NOT comment:(karaoke OR mix OR demo)', $http->urls()[1]);
    }

    #[Test]
    public function it_tries_the_isrc_first(): void
    {
        $http = new FakeHttpClient(['isrc/USABC9912345' => [['recordings' => [self::RECORDING]]]]);

        self::assertCount(1, $this->source($http)->search(new TrackQuery('First', 'Test Song', isrc: 'USABC9912345')));
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_searches_by_name_when_the_isrc_is_unknown(): void
    {
        $http = new FakeHttpClient(['isrc/' => [new Response(404)], 'recording' => [['recordings' => [self::RECORDING]]]]);

        self::assertCount(1, $this->source($http)->search(new TrackQuery('First', 'Test Song', isrc: 'USABC9912345')));
    }

    #[Test]
    public function it_adds_one_working_link_per_service(): void
    {
        $http = new FakeHttpClient(['recording/abc' => [['isrcs' => ['USABC9900001'], 'relations' => [
            ['url' => ['resource' => 'https://open.spotify.com/track/old'], 'ended' => true],
            ['url' => ['resource' => 'https://open.spotify.com/track/1'], 'ended' => false],
            ['url' => ['resource' => 'https://open.spotify.com/track/2'], 'ended' => false],
            ['url' => ['resource' => 'https://example.com/chart'], 'ended' => false],
            ['type' => 'performance'],
        ]]]]);

        $candidate = $this->source($http)->complete(new TrackCandidate('musicbrainz', 'abc', 'First', 'Test Song'));

        self::assertCount(1, $candidate->links);
        self::assertSame(Service::Spotify, $candidate->links[0]->service);
        self::assertSame('https://open.spotify.com/track/1', $candidate->links[0]->url);
        self::assertSame(['USABC9900001'], $candidate->isrcs);
    }

    private function source(FakeHttpClient $http): MusicBrainzSource
    {
        return new MusicBrainzSource(new JsonClient($http, 'test', 0, new FakeTimer()));
    }
}
