<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Audio;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Audio\TagResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TagResolverTest extends TestCase
{
    #[Test]
    public function it_prefers_cart_data_and_complete_tags(): void
    {
        $tags = $this->select([
            'id3v1' => ['title' => ['A Title That Was Cut Off At Th'], 'album' => ['Short']],
            'id3v2' => ['title' => ['A Title That Was Cut Off At Thirty'], 'artist' => ['Tagged']],
            'cart' => ['artist' => ['Cart Artist']],
        ]);

        self::assertSame('Cart Artist', $tags->artist());
        self::assertSame('A Title That Was Cut Off At Thirty', $tags->title());
        self::assertSame('Short', $tags->album());
    }

    #[Test]
    public function it_uses_the_broadcast_description_last(): void
    {
        $bext = ['title' => ['A long description']];

        self::assertSame('Real', $this->select(['riff' => ['title' => ['A long description', 'Real']], 'bext' => $bext])->title());
        self::assertSame('A long description', $this->select(['riff' => $bext, 'bext' => $bext])->title());
    }

    #[Test]
    public function it_ignores_placeholders_and_playout_settings(): void
    {
        $tags = $this->select(['riff' => [
            'artist' => ['Unknown Artist'],
            'product' => ['PlayoutONE Meta Data,1995,1,0,1,2189,SONG'],
        ]]);

        self::assertNull($tags->artist());
        self::assertNull($tags->album());
    }

    #[Test]
    #[TestWith(['USABC9912345', 'USABC9912345'])]
    #[TestWith(['ISRC us-abc-99-12345', 'USABC9912345'])]
    #[TestWith(['12345', null])]
    public function it_validates_the_isrc(string $value, ?string $expected): void
    {
        self::assertSame($expected, $this->select(['id3v2' => ['isrc' => [$value]]])->isrc());
    }

    #[Test]
    #[TestWith(['1999', 1999])]
    #[TestWith(['1999-05-01', 1999])]
    #[TestWith(['01/05/1999', 1999])]
    #[TestWith(['soon', null])]
    public function it_finds_the_year(string $value, ?int $expected): void
    {
        self::assertSame($expected, $this->select(['id3v2' => ['date' => [$value]]])->year());
    }

    /**
     * @param array{int|null, int|null} $expected
     */
    #[Test]
    #[TestWith(['3', null, [3, null]])]
    #[TestWith(['3/12', null, [3, 12]])]
    #[TestWith(['03-12', null, [3, 12]])]
    #[TestWith(['3', '12', [3, 12]])]
    #[TestWith(['0/0', null, [null, null]])]
    #[TestWith(['A1', null, [null, null]])]
    public function it_splits_the_track_number(string $track, ?string $total, array $expected): void
    {
        $tags = ['tracknumber' => [$track]];

        if ($total !== null) {
            $tags['tracktotal'] = [$total];
        }

        $position = $this->select(['vorbiscomment' => $tags])->trackPosition();

        self::assertSame($expected, [$position->number, $position->total]);
    }

    #[Test]
    #[TestWith(['label'])]
    #[TestWith(['organization'])]
    #[TestWith(['publisher'])]
    public function it_finds_the_label_under_any_common_name(string $name): void
    {
        self::assertSame('Verve', $this->select(['vorbiscomment' => [$name => ['Verve']]])->label());
    }

    #[Test]
    #[TestWith(['id3v2', 'musicbrainz recording id', 'musicbrainz album id'])]
    #[TestWith(['vorbiscomment', 'musicbrainz_trackid', 'musicbrainz_albumid'])]
    #[TestWith(['quicktime', 'musicbrainz track id', 'musicbrainz album id'])]
    #[TestWith(['asf', 'musicbrainz track id', 'musicbrainz album id'])]
    public function it_finds_musicbrainz_ids(string $type, string $recording, string $release): void
    {
        $tags = $this->select([$type => [
            'musicbrainz_releasetrackid' => ['00000000-0000-4000-8000-000000000000'],
            'musicbrainz release track id' => ['00000000-0000-4000-8000-000000000000'],
            $recording => ['junk', 'B1A9C0E9-D987-4042-AE91-78D6A3267D69'],
            $release => ['c1a9c0e9-d987-4042-ae91-78d6a3267d69'],
        ]]);

        self::assertSame('b1a9c0e9-d987-4042-ae91-78d6a3267d69', $tags->musicBrainzRecordingId());
        self::assertSame('c1a9c0e9-d987-4042-ae91-78d6a3267d69', $tags->musicBrainzReleaseId());
    }

    #[Test]
    public function it_ignores_musicbrainz_ids_that_are_not_valid(): void
    {
        self::assertNull($this->select(['vorbiscomment' => ['musicbrainz_trackid' => ['x OR artist:y']]])->musicBrainzRecordingId());
    }

    /**
     * @param array<string, array<string, list<string>>> $tags
     */
    private function select(array $tags): TagResolver
    {
        return new TagResolver(new AudioFile(AudioFormat::Wav, 1.0, $tags));
    }
}
