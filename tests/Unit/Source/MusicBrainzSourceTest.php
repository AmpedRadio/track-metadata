<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Source;

use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\MusicBrainzSource;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Tests\FakeTimer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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
        'artist-credit' => [['name' => 'First', 'artist' => ['id' => 'first-artist'], 'joinphrase' => ' feat. '], ['name' => 'Second', 'joinphrase' => '']],
        'releases' => [
            ['title' => 'Greatest Hits', 'date' => '1998', 'release-group' => ['id' => 'hits', 'primary-type' => 'Album', 'secondary-types' => ['Compilation']]],
            ['title' => 'Later Album', 'date' => '2005', 'release-group' => ['primary-type' => 'Album']],
            ['title' => 'First Album', 'date' => '1999', 'release-group' => ['id' => 'first', 'primary-type' => 'Album']],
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
        self::assertSame('first-artist', $found[0]->artistId);
        self::assertSame('live, 1999: Test Hall', $found[0]->note);
        self::assertSame(180.5, $found[0]->duration);
        self::assertSame(1999, $found[0]->year);
        self::assertSame(['USABC9912345'], $found[0]->isrcs);
        self::assertSame(4, $found[0]->releaseCount);
    }

    #[Test]
    public function it_picks_the_album_whose_cover_suits_the_track(): void
    {
        $groups = [];

        foreach ([null, 'Greatest Hits (Deluxe)', 'Unknown Album'] as $album) {
            $http = new FakeHttpClient(['recording' => [['recordings' => [self::RECORDING]]]]);
            $groups[] = $this->source($http)->search(new TrackQuery('First', 'Test Song', album: $album))[0]->releaseGroupId ?? null;
        }

        self::assertSame(['first', 'hits', null], $groups);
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
    public function it_picks_the_edition_sold_in_the_country(): void
    {
        $edition = static fn(string $id, string $country, string $date): array => [
            'id' => $id, 'title' => 'Album', 'country' => $country, 'date' => $date, 'release-group' => ['id' => 'group', 'primary-type' => 'Album'],
        ];
        $recording = ['releases' => [$edition('japan', 'JP', '1967'), $edition('reissue', 'US', '1987'), $edition('us', 'US', '1968')]] + self::RECORDING;
        $ids = [];

        foreach (['US', 'CA'] as $country) {
            $http = new FakeHttpClient(['recording' => [['recordings' => [$recording]]]]);
            $ids[] = $this->source($http)->search(new TrackQuery('First', 'Test Song', country: $country))[0]->releaseId ?? null;
        }

        self::assertSame(['us', 'japan'], $ids);
    }

    #[Test]
    public function it_finds_the_record_label(): void
    {
        $http = new FakeHttpClient(['release/' => [
            ['label-info' => [['label' => null], ['label' => ['name' => 'Sub Pop']]]],
            ['label-info' => [['label' => ['name' => '[no label]']]]],
            [],
        ]]);
        $source = $this->source($http);

        self::assertSame(['Sub Pop', null, null], [$source->label('a'), $source->label('b'), $source->label('c')]);
        self::assertStringContainsString('release/a?inc=labels', $http->urls()[0]);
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
        $http = new FakeHttpClient(['query=isrc%3A%22USABC9912345%22' => [['recordings' => [self::RECORDING]]]]);

        self::assertCount(1, $this->source($http)->search(new TrackQuery('First', 'Test Song', isrc: 'USABC9912345')));
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_tries_the_musicbrainz_id_before_the_isrc(): void
    {
        $http = new FakeHttpClient(['query=rid%3A%22abc%22' => [['recordings' => [self::RECORDING]]]]);
        $query = new TrackQuery('First', 'Test Song', isrc: 'USABC9912345', musicBrainzRecordingId: 'abc');

        self::assertCount(1, $this->source($http)->search($query));
        self::assertCount(1, $http->requests);
    }

    #[Test]
    public function it_searches_by_name_when_the_musicbrainz_id_is_another_songs(): void
    {
        $other = ['id' => 'wrong', 'title' => 'Different', 'artist-credit' => [['name' => 'Nobody']]] + self::RECORDING;
        $http = new FakeHttpClient(['query=rid' => [['recordings' => [$other]]], 'query=recording' => [['recordings' => [self::RECORDING]]]]);
        $found = $this->source($http)->search(new TrackQuery('First', 'Test Song', musicBrainzRecordingId: 'wrong'));

        self::assertSame(['abc'], array_column($found, 'id'));
    }

    #[Test]
    public function it_uses_the_edition_named_in_the_file(): void
    {
        $release = static fn(string $id, string $title, string $country): array => [
            'id' => $id, 'title' => $title, 'country' => $country, 'date' => '1999', 'release-group' => ['id' => "{$title} group", 'primary-type' => 'Album'],
        ];
        $recording = ['releases' => [$release('us', 'Album', 'US'), $release('jp', 'Album', 'JP'), $release('other', 'Other', 'US')]] + self::RECORDING;
        $editions = [];

        foreach (['jp', 'other', 'unknown'] as $id) {
            $http = new FakeHttpClient(['recording' => [['recordings' => [$recording]]]]);
            $found = $this->source($http)->search(new TrackQuery('First', 'Test Song', musicBrainzReleaseId: $id))[0];
            $editions[] = [$found->releaseId, $found->album, $found->releaseGroupId];
        }

        self::assertSame([['jp', 'Album', 'Album group'], ['other', 'Other', 'Other group'], ['us', 'Album', 'Album group']], $editions);
    }

    #[Test]
    public function it_searches_by_name_when_the_isrc_is_another_songs(): void
    {
        $other = ['id' => 'wrong', 'title' => 'Different', 'artist-credit' => [['name' => 'Nobody']]] + self::RECORDING;
        $http = new FakeHttpClient(['query=isrc' => [['recordings' => [$other]]], 'query=recording' => [['recordings' => [self::RECORDING]]]]);
        $found = $this->source($http)->search(new TrackQuery('First', 'Test Song', isrc: 'USABC9912345'));

        self::assertSame(['abc'], array_column($found, 'id'));
    }

    #[Test]
    public function it_searches_by_name_when_the_isrc_is_unknown(): void
    {
        $http = new FakeHttpClient(['query=isrc' => [['recordings' => []]], 'query=recording' => [['recordings' => [self::RECORDING]]]]);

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

    #[Test]
    #[TestWith([', and '])]
    #[TestWith([' & '])]
    #[TestWith([', '])]
    #[TestWith(['/'])]
    public function it_keeps_the_text_between_artists_and_finds_the_right_one(string $joinPhrase): void
    {
        $recording = ['artist-credit' => [
            ['name' => 'Queen', 'joinphrase' => $joinPhrase, 'artist' => ['id' => 'queen']],
            ['name' => 'David Bowie', 'artist' => ['id' => 'bowie']],
        ]] + self::RECORDING;
        $http = new FakeHttpClient(['recording' => [['recordings' => [$recording]]]]);
        $candidate = $this->source($http)->search(new TrackQuery('David Bowie', 'Test Song'))[0];

        self::assertSame("Queen{$joinPhrase}David Bowie", $candidate->artist);
        self::assertSame('bowie', $candidate->artistId);
    }

    #[Test]
    #[TestWith([VersionType::Extended])]
    #[TestWith([VersionType::RadioEdit])]
    #[TestWith([VersionType::Remix])]
    public function it_does_not_exclude_mixes_when_one_is_wanted(VersionType $version): void
    {
        $http = new FakeHttpClient(['recording' => [[]]]);
        $this->source($http)->search(new TrackQuery('Artist', 'Song', versions: [$version]));

        self::assertStringContainsString('NOT comment:(live OR karaoke OR demo)', $http->urls()[0]);
    }

    private function source(FakeHttpClient $http): MusicBrainzSource
    {
        return new MusicBrainzSource(new JsonClient($http, 'test', 0, new FakeTimer()));
    }
}
