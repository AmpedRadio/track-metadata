<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Lookup;

use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentClassification;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\Source\ArtworkSourceInterface;
use AmpedRadio\TrackMetadata\Source\CachedArtworkSource;
use AmpedRadio\TrackMetadata\Source\CoverArtArchiveSource;
use AmpedRadio\TrackMetadata\Source\ItunesSource;
use AmpedRadio\TrackMetadata\Source\MusicBrainzSource;
use AmpedRadio\TrackMetadata\Source\SourceCache;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceType;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\Tests\ArrayCache;
use AmpedRadio\TrackMetadata\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Tests\FakeTimer;
use AmpedRadio\TrackMetadata\TrackProfile;
use AmpedRadio\TrackMetadata\TrackProfiler;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);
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
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);
        $jingle = new TrackProfile('A', 'B', null, 'A', 'B', classification: new ContentClassification(ContentType::NotSong));

        // Nothing is prepared for a second request, so one would fail the test.
        self::assertFalse($profiler->lookUp($jingle, evenIfNotSong: true)->skipped);
        self::assertTrue($profiler->lookUp($jingle)->skipped);
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_needs_an_artist_and_a_title(): void
    {
        $http = new FakeHttpClient([]);
        $profiler = new TrackProfiler(httpClient: $http);

        self::assertSame([], $profiler->lookUp($profiler->fromString('Station Name'))->matches);
        self::assertSame([], $http->requests);
    }

    #[Test]
    public function it_refuses_a_country_that_is_not_a_code(): void
    {
        $profiler = new TrackProfiler(httpClient: new FakeHttpClient([]));

        $this->expectException(InvalidArgumentException::class);

        $profiler->lookUp($profiler->fromText('A', 'B'), country: 'England');
    }

    #[Test]
    public function it_searches_the_chosen_country(): void
    {
        $http = new FakeHttpClient(['itunes' => [[]]]);
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes], country: 'CA'), httpClient: $http);
        $track = $profiler->fromText('A', 'B');

        self::assertSame('GB', $profiler->lookUp($track, country: 'gb')->country);
        self::assertStringContainsString('country=GB', $http->urls()[0]);
    }

    #[Test]
    public function it_keeps_the_albums_own_name_when_the_match_is_from_another_release(): void
    {
        $http = new FakeHttpClient(['itunes' => [self::ITUNES]]);
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);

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
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http, cache: new ArrayCache());
        $track = $profiler->fromText('Beyonce', 'Halo');

        self::assertEquals($profiler->lookUp($track), $profiler->lookUp($track));
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_adds_album_covers_in_the_order_of_the_sources(): void
    {
        $result = $this->lookUpWithCovers(new Response(307), [SourceType::CoverArtArchive, SourceType::Itunes, SourceType::MusicBrainz]);

        self::assertSame(['cover-art-archive', 'cover-art-archive', 'cover-art-archive', 'itunes', 'itunes'], array_column($result->artwork, 'source'));
        self::assertSame('https://coverartarchive.org/release-group/group/front-500', $result->artwork[0]->url);
        self::assertSame([], $result->problems);
    }

    #[Test]
    public function it_keeps_everything_else_when_covers_are_missing_or_unavailable(): void
    {
        $sources = [SourceType::Itunes, SourceType::MusicBrainz, SourceType::CoverArtArchive];
        $missing = $this->lookUpWithCovers(new Response(404), $sources);
        $down = $this->lookUpWithCovers(new Response(500), $sources);

        self::assertSame([], $missing->problems);
        self::assertSame(['cover-art-archive'], array_keys($down->problems));

        foreach ([$missing, $down] as $result) {
            self::assertSame(['itunes', 'itunes'], array_column($result->artwork, 'source'));
            self::assertCount(2, $result->links);
        }
    }

    #[Test]
    public function it_does_not_fetch_the_cover_of_another_album(): void
    {
        // Nothing is prepared for the cover, so asking for it would fail the test.
        self::assertCount(2, $this->lookUpWithCovers(null, [SourceType::Itunes, SourceType::MusicBrainz, SourceType::CoverArtArchive], 'Other Album')->artwork);
    }

    #[Test]
    public function it_remembers_covers_and_their_absence(): void
    {
        $cache = new ArrayCache();
        $source = $this->createMock(ArtworkSourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->expects(self::exactly(2))->method('artwork')->willReturnMap([
            ['known', [new ArtworkLink('https://example.com/1', 500, 'test')]],
            ['unknown', []],
        ]);
        $cached = new CachedArtworkSource($source, new SourceCache($cache, ttl: 604_800));

        self::assertEquals($cached->artwork('known'), $cached->artwork('known'));
        self::assertEquals($cached->artwork('unknown'), $cached->artwork('unknown'));
        self::assertSame([604_800, 86_400], array_values($cache->ttls));
    }

    #[Test]
    public function it_prefers_the_well_known_recording_over_a_rare_one_with_a_shorter_credit(): void
    {
        $source = self::createStub(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->method('search')->willReturn([
            new TrackCandidate('test', 'rare', 'Tom Petty', 'American Girl', releaseCount: 1),
            new TrackCandidate('test', 'known', 'Tom Petty and the Heartbreakers', 'American Girl', releaseCount: 90),
        ]);
        $source->method('complete')->willReturnArgument(0);
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [$source]));

        self::assertSame('Tom Petty and the Heartbreakers', $profiler->lookUp($profiler->fromText('Tom Petty', 'American Girl'))->track->artist);
    }

    #[Test]
    public function it_does_not_repeat_a_featured_artist_who_is_credited_already(): void
    {
        $http = new FakeHttpClient(['itunes' => [['results' => [['trackId' => 1, 'artistName' => 'Charli xcx & John Cale', 'trackName' => 'House']]]]]);
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);
        $track = $profiler->lookUp($profiler->fromText('Charli XCX', 'House (feat. John Cale)'))->track;

        self::assertSame('Charli xcx & John Cale', $track->displayArtist);
        self::assertSame([], $track->featuredArtists);
    }

    #[Test]
    public function it_adds_the_record_label_only_when_asked_and_needed(): void
    {
        $search = ['recordings' => [[
            'id' => 'main', 'title' => 'Halo', 'artist-credit' => [['name' => 'Beyoncé']],
            'releases' => [['id' => 'edition', 'title' => 'I Am', 'release-group' => ['id' => 'group']]],
        ]]];

        foreach ([[false, null, null, 2], [true, 'Own', 'Own', 2], [true, null, 'Columbia', 3]] as [$include, $known, $expected, $requests]) {
            $http = new FakeHttpClient([
                'recording/main' => [[]],
                'recording?' => [$search],
                'release/edition' => [['label-info' => [['label' => ['name' => 'Columbia']]]]],
            ]);
            $source = new MusicBrainzSource(new JsonClient($http, 'test', 0, new FakeTimer()));
            $profiler = new TrackProfiler(new ProfilerConfig(sources: [$source], includeLabel: $include), cache: new ArrayCache());
            $track = $profiler->fromText('Beyonce', 'Halo', label: $known);

            $labels = [$profiler->lookUp($track)->track->label, $profiler->lookUp($track)->track->label];

            self::assertSame([$expected, $expected], $labels);
            self::assertCount($requests, $http->requests);
        }
    }

    /**
     * @param list<string> $labels
     */
    #[Test]
    #[TestWith(['Halo (Remastered)', 'Halo', ['Remastered']])]
    #[TestWith(['Halo', 'Halo', []])]
    #[TestWith(['Halo (Radio Edit)', 'Halo (Radio Edit)', ['Radio Edit']])]
    public function it_keeps_the_version_labels_the_track_came_with(string $title, string $displayTitle, array $labels): void
    {
        $http = new FakeHttpClient(['itunes' => [['results' => [['trackId' => 1, 'artistName' => 'Beyoncé', 'trackName' => 'Halo (Radio Version)']]]]]);
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [SourceType::Itunes]), httpClient: $http);
        $result = $profiler->lookUp($profiler->fromText('Beyonce', $title));

        self::assertCount(1, $result->matches);
        self::assertSame($displayTitle, $result->track->displayTitle);
        self::assertSame($labels, array_column($result->track->versions, 'label'));
    }

    #[Test]
    public function it_accepts_a_custom_source(): void
    {
        $source = new class implements SourceInterface {
            #[Override]
            public function name(): string
            {
                return 'mine';
            }

            #[Override]
            public function search(TrackQuery $query): array
            {
                return [new TrackCandidate('mine', '1', $query->artist, $query->title, year: 1970)];
            }

            #[Override]
            public function complete(TrackCandidate $candidate): TrackCandidate
            {
                return $candidate;
            }
        };
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [$source]), httpClient: new FakeHttpClient([]));

        self::assertSame(1970, $profiler->lookUp($profiler->fromText('A', 'B'))->track->year);
    }

    #[Test]
    public function it_uses_itunes_and_musicbrainz_by_default(): void
    {
        $http = new FakeHttpClient(['itunes' => [[]], 'musicbrainz' => [[]]]);
        $profiler = new TrackProfiler(httpClient: $http);
        $profiler->lookUp($profiler->fromText('A', 'B'));

        self::assertCount(2, $http->requests);
    }

    #[Test]
    #[TestWith(['Halo (Extended Mix)', null])]
    #[TestWith(['Halo (Remastered)', 'USSM10804556'])]
    #[TestWith(['Halo', 'USSM10804556'])]
    public function it_only_takes_the_isrc_of_the_same_version(string $title, ?string $isrc): void
    {
        $http = new FakeHttpClient(['recording/main' => [self::DETAILS], 'recording?' => [self::SEARCH]]);
        $source = new MusicBrainzSource(new JsonClient($http, 'test', 0, new FakeTimer()));
        $profiler = new TrackProfiler(new ProfilerConfig(sources: [$source]));
        $result = $profiler->lookUp($profiler->fromText('Beyonce', $title));

        self::assertCount(1, $result->matches);
        self::assertSame($isrc, $result->track->isrc);
    }

    #[Test]
    public function it_gives_the_same_artwork_with_and_without_a_cache(): void
    {
        $source = new class implements SourceInterface, ArtworkSourceInterface {
            #[Override]
            public function name(): string
            {
                return 'both';
            }

            #[Override]
            public function search(TrackQuery $query): array
            {
                return [new TrackCandidate(
                    source: 'both',
                    id: '1',
                    artist: 'A',
                    title: 'B',
                    album: 'C',
                    releaseGroupId: 'group',
                    artwork: [new ArtworkLink(url: 'https://example.com/own', size: null, source: 'both')],
                )];
            }

            #[Override]
            public function complete(TrackCandidate $candidate): TrackCandidate
            {
                return $candidate;
            }

            #[Override]
            public function artwork(string $releaseGroupId): array
            {
                return [new ArtworkLink(url: "https://example.com/{$releaseGroupId}", size: null, source: 'both')];
            }
        };

        foreach ([null, new ArrayCache()] as $cache) {
            $profiler = new TrackProfiler(new ProfilerConfig(sources: [$source]), cache: $cache);
            $artwork = $profiler->lookUp($profiler->fromText('A', 'B'))->artwork;

            self::assertSame(['https://example.com/own', 'https://example.com/group'], array_column($artwork, 'url'));
        }
    }

    /**
     * @param list<SourceType> $sources
     */
    private function lookUpWithCovers(?Response $cover, array $sources, ?string $album = null): LookupResult
    {
        $search = ['recordings' => [[
            'id' => 'main', 'title' => 'Halo', 'artist-credit' => [['name' => 'Beyoncé']], 'first-release-date' => '2008',
            'releases' => [['title' => 'I Am', 'date' => '2008', 'release-group' => ['id' => 'group', 'primary-type' => 'Album']]],
        ]]];
        $http = new FakeHttpClient([
            'itunes' => [self::ITUNES],
            'recording/main' => [self::DETAILS],
            'recording?' => [$search],
            'coverartarchive.org' => $cover === null ? [] : [$cover],
        ]);
        $client = new JsonClient($http, 'test', 0, new FakeTimer());
        $profiler = new TrackProfiler(new ProfilerConfig(sources: array_map(static fn(SourceType $type) => match ($type) {
            SourceType::Itunes => new ItunesSource($client),
            SourceType::MusicBrainz => new MusicBrainzSource($client),
            SourceType::CoverArtArchive => new CoverArtArchiveSource($client),
        }, $sources)));

        return $profiler->lookUp($profiler->fromText('Beyonce', 'Halo', $album));
    }

    /**
     * Uses both built-in sources, without really waiting between calls.
     */
    private function profiler(FakeHttpClient $http): TrackProfiler
    {
        $client = new JsonClient($http, 'test', 0, new FakeTimer());

        return new TrackProfiler(new ProfilerConfig(sources: [new ItunesSource($client), new MusicBrainzSource($client)]));
    }
}
