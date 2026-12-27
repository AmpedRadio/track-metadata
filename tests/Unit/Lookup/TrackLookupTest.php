<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Tests\Unit\Lookup;

use GuzzleHttp\Psr7\Response;
use Mavrck\MusicianProfiler\Config\ProfilerConfig;
use Mavrck\MusicianProfiler\Content\ContentClassification;
use Mavrck\MusicianProfiler\Content\ContentType;
use Mavrck\MusicianProfiler\Http\JsonClient;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\MusicianProfiler;
use Mavrck\MusicianProfiler\Source\ItunesSource;
use Mavrck\MusicianProfiler\Source\MusicBrainzSource;
use Mavrck\MusicianProfiler\Source\SourceInterface;
use Mavrck\MusicianProfiler\Source\SourceType;
use Mavrck\MusicianProfiler\Source\TrackCandidate;
use Mavrck\MusicianProfiler\Source\TrackQuery;
use Mavrck\MusicianProfiler\Tests\ArrayCache;
use Mavrck\MusicianProfiler\Tests\FakeHttpClient;
use Mavrck\MusicianProfiler\Tests\FakeTimer;
use Mavrck\MusicianProfiler\TrackProfile;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TrackLookupTest extends TestCase
{
    private const array ITUNES = ['results' => [
        [
            'trackId' => 2, 'artistName' => 'Beyoncé', 'trackName' => 'Halo (Live)',
            'trackViewUrl' => 'https://music.apple.com/us/album/live',
        ],
        [
            'trackId' => 1, 'artistName' => 'Beyoncé', 'trackName' => 'Halo', 'collectionName' => 'I Am',
            'releaseDate' => '2008-11-17', 'primaryGenreName' => 'Pop',
            'trackViewUrl' => 'https://music.apple.com/us/album/halo', 'artworkUrl100' => 'https://example.com/100x100bb.jpg',
        ],
    ]];

    private const array SEARCH = ['recordings' => [
        ['id' => 'rare', 'title' => 'Halo', 'artist-credit' => [['name' => 'Beyoncé']], 'releases' => [['title' => 'X']]],
        ['id' => 'main', 'title' => 'Halo', 'artist-credit' => [['name' => 'Beyoncé']], 'releases' => [['title' => 'I Am'], ['title' => 'I Am']]],
    ]];

    private const array DETAILS = ['isrcs' => ['USSM10804556'], 'relations' => [
        ['url' => ['resource' => 'https://music.apple.com/gb/other']],
        ['url' => ['resource' => 'https://open.spotify.com/track/1']],
    ]];

    #[Test]
    public function it_combines_the_sources(): void
    {
        $http = new FakeHttpClient(['itunes' => [self::ITUNES], 'recording/main' => [self::DETAILS], 'recording?' => [self::SEARCH]]);
        $profiler = $this->profiler($http);
        $result = $profiler->lookUp($profiler->fromText('beyonce', 'halo'));

        self::assertSame(1.0, $result->confidence);
        self::assertSame('Beyoncé', $result->track->displayArtist);
        self::assertSame('Halo', $result->track->displayTitle);
        self::assertSame('I Am', $result->track->album);
        self::assertSame('USSM10804556', $result->track->isrc);
        self::assertSame(2008, $result->track->year);
        self::assertSame('Pop', $result->track->genre);
        self::assertSame('beyonce', $result->track->originalArtist);
        self::assertSame('beyonce', $result->original->displayArtist);
        self::assertSame([Service::Spotify, Service::AppleMusic], array_column($result->links, 'service'));
        self::assertSame('https://music.apple.com/us/album/halo', $result->links[1]->url);
        self::assertSame(600, $result->artwork[0]->size);
        self::assertSame(['1', 'main'], array_map(static fn($match) => $match->candidate->id, $result->matches));
        self::assertCount(4, $result->candidates);
        self::assertSame([], $result->problems);
    }

    #[Test]
    public function it_carries_on_when_a_source_is_down(): void
    {
        $http = new FakeHttpClient(['itunes' => [new Response(403)], 'recording/main' => [new Response(500)], 'recording?' => [self::SEARCH]]);
        $profiler = $this->profiler($http);
        $result = $profiler->lookUp($profiler->fromText('Beyonce', 'Halo'));

        self::assertSame(['itunes', 'musicbrainz'], array_keys($result->problems));
        self::assertSame('Beyoncé', $result->track->artist);
        self::assertSame([], $result->links);
    }

    #[Test]
    public function it_returns_suggestions_but_no_links_when_nothing_fits(): void
    {
        $http = new FakeHttpClient(['itunes' => [['results' => [self::ITUNES['results'][0]]]]]);
        $profiler = new MusicianProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);
        $track = $profiler->fromText('Beyonce', 'Halo');
        $result = $profiler->lookUp($track);

        self::assertSame($track, $result->track);
        self::assertSame(0.0, $result->confidence);
        self::assertSame([], $result->links);
        self::assertSame([], $result->matches);
        self::assertCount(1, $result->candidates);
    }

    #[Test]
    public function it_does_not_look_up_station_audio_unless_told_to(): void
    {
        $http = new FakeHttpClient(['itunes' => [[]]]);
        $profiler = new MusicianProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);
        $jingle = new TrackProfile('A', 'B', null, 'A', 'B', classification: new ContentClassification(ContentType::NotSong));

        self::assertTrue($profiler->lookUp($jingle)->skipped);
        self::assertSame([], $http->requests);

        self::assertFalse($profiler->lookUp($jingle, evenIfNotSong: true)->skipped);
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_needs_an_artist_and_a_title(): void
    {
        $http = new FakeHttpClient([]);
        $profiler = new MusicianProfiler(httpClient: $http);

        self::assertSame([], $profiler->lookUp($profiler->fromString('Station Name'))->matches);
        self::assertSame([], $http->requests);
    }

    #[Test]
    public function it_searches_the_chosen_country(): void
    {
        $http = new FakeHttpClient(['itunes' => [[]]]);
        $profiler = new MusicianProfiler(new ProfilerConfig(sources: [SourceType::Itunes], country: 'CA'), httpClient: $http);
        $track = $profiler->fromText('A', 'B');

        self::assertSame('GB', $profiler->lookUp($track, country: 'gb')->country);
        self::assertStringContainsString('country=GB', $http->urls()[0]);
    }

    #[Test]
    public function it_keeps_the_albums_own_name_when_the_match_is_from_another_release(): void
    {
        $http = new FakeHttpClient(['itunes' => [self::ITUNES]]);
        $profiler = new MusicianProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);

        self::assertSame('Greatest Hits', $profiler->lookUp($profiler->fromText('Beyonce', 'Halo', 'Greatest Hits'))->track->album);
    }

    #[Test]
    public function it_prefers_the_original_album_and_its_artwork(): void
    {
        $song = static fn(int $id, string $album): array => [
            'trackId' => $id, 'artistName' => 'Santana', 'trackName' => 'Smooth', 'collectionName' => $album,
            'releaseDate' => '2007-01-01', 'artworkUrl100' => "https://example.com/{$id}.jpg",
        ];
        $responses = [
            'itunes' => [['results' => [$song(1, 'Ultimate Santana'), $song(2, 'Supernatural (Legacy Edition)')]]],
            'recording/x' => [[]],
            'recording?' => [['recordings' => [[
                'id' => 'x', 'title' => 'Smooth', 'artist-credit' => [['name' => 'Santana']], 'first-release-date' => '1999-06-15',
                'releases' => [['title' => 'Supernatural', 'date' => '1999-06-15', 'release-group' => ['primary-type' => 'Album']]],
            ]]]],
        ];

        $profiler = $this->profiler(new FakeHttpClient($responses));
        $result = $profiler->lookUp($profiler->fromText('Santana', 'Smooth'));
        self::assertSame('Supernatural', $result->track->album);
        self::assertSame(1999, $result->track->year);
        self::assertSame('https://example.com/2.jpg', $result->artwork[0]->url);

        $profiler = $this->profiler(new FakeHttpClient($responses));
        $result = $profiler->lookUp($profiler->fromText('Santana', 'Smooth', 'Ultimate Santana'));
        self::assertSame('Ultimate Santana', $result->track->album);
        self::assertSame('https://example.com/1.jpg', $result->artwork[0]->url);
    }

    #[Test]
    public function it_needs_no_requests_for_a_song_in_the_cache(): void
    {
        $http = new FakeHttpClient(['itunes' => [self::ITUNES]]);
        $profiler = new MusicianProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http, cache: new ArrayCache());
        $track = $profiler->fromText('Beyonce', 'Halo');

        self::assertEquals($profiler->lookUp($track), $profiler->lookUp($track));
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_accepts_a_custom_source(): void
    {
        $source = new class implements SourceInterface {
            public function name(): string
            {
                return 'mine';
            }

            public function search(TrackQuery $query): array
            {
                return [new TrackCandidate('mine', '1', $query->artist, $query->title, year: 1970)];
            }

            public function complete(TrackCandidate $candidate): TrackCandidate
            {
                return $candidate;
            }
        };
        $profiler = new MusicianProfiler(new ProfilerConfig(sources: [$source]), httpClient: new FakeHttpClient([]));

        self::assertSame(1970, $profiler->lookUp($profiler->fromText('A', 'B'))->track->year);
    }

    /**
     * Uses both built-in sources, without really waiting between calls.
     */
    private function profiler(FakeHttpClient $http): MusicianProfiler
    {
        $client = new JsonClient($http, 'test', 0, new FakeTimer());

        return new MusicianProfiler(new ProfilerConfig(sources: [new ItunesSource($client), new MusicBrainzSource($client)]));
    }

    #[Test]
    public function it_uses_itunes_and_musicbrainz_by_default(): void
    {
        $http = new FakeHttpClient(['itunes' => [[]], 'musicbrainz' => [[]]]);
        $profiler = new MusicianProfiler(httpClient: $http);
        $profiler->lookUp($profiler->fromText('A', 'B'));

        self::assertCount(2, $http->requests);
    }
}
