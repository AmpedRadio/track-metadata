<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Tests\Unit;

use InvalidArgumentException;
use Mavrck\MusicianProfiler\ContentType;
use Mavrck\MusicianProfiler\MusicianProfiler;
use Mavrck\MusicianProfiler\Options;
use Mavrck\MusicianProfiler\Tests\WavFile;
use Mavrck\MusicianProfiler\Text\FeaturedArtistPlacement;
use Mavrck\MusicianProfiler\Text\VersionType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MusicianProfilerTest extends TestCase
{
    private WavFile $wav;

    protected function setUp(): void
    {
        $this->wav = new WavFile();
    }

    protected function tearDown(): void
    {
        $this->wav->cleanUp();
    }

    #[Test]
    #[TestWith(['tone.mp3', 'USABC9912345'])]
    #[TestWith(['tone.flac', 'USABC9912345'])]
    #[TestWith(['tone.m4a', null])]
    #[TestWith(['tone.wav', null])]
    #[TestWith(['tone.aiff', null])]
    #[TestWith(['tone.ogg', null])]
    #[TestWith(['tone.opus', null])]
    public function it_profiles_a_tagged_file(string $name, ?string $isrc): void
    {
        $track = new MusicianProfiler()->fromFile(__DIR__ . '/../fixtures/' . $name);

        self::assertSame('Björk Test', $track->displayArtist);
        self::assertSame('Señal', $track->displayTitle);
        self::assertSame('Señal (Remastered 2011)', $track->originalTitle);
        self::assertSame('Test Album', $track->album);
        self::assertSame(1999, $track->year);
        self::assertSame(3, $track->trackNumber);
        self::assertSame($isrc, $track->isrc);
        self::assertSame(ContentType::Unknown, $track->classification->type);
    }

    #[Test]
    public function it_prefers_cart_data_over_the_broadcast_description(): void
    {
        $track = new MusicianProfiler()->fromFile($this->wav->create([
            'bext' => WavFile::bext('A long description of the recording'),
            'cart' => WavFile::cart('Feeling Good', 'Simone', 'MUS'),
        ]));

        self::assertSame('Simone', $track->artist);
        self::assertSame('Feeling Good', $track->title);
        self::assertSame(ContentType::Song, $track->classification->type);
    }

    #[Test]
    #[TestWith(['UTF-8'])]
    #[TestWith(['Windows-1252'])]
    public function it_reads_accents_in_wav_files(string $encoding): void
    {
        $title = mb_convert_encoding('Señal', $encoding, 'UTF-8');
        $artist = mb_convert_encoding('Björk', $encoding, 'UTF-8');

        foreach ([
            ['LIST' => WavFile::info(['INAM' => $title, 'IART' => $artist])],
            ['cart' => WavFile::cart($title, $artist)],
            ['bext' => WavFile::bext("{$artist} - {$title}")],
        ] as $chunks) {
            $track = new MusicianProfiler()->fromFile($this->wav->create($chunks));

            self::assertSame('Björk', $track->artist);
            self::assertSame('Señal', $track->title);
        }
    }

    #[Test]
    public function it_recognises_a_jingle(): void
    {
        $path = $this->wav->create(['cart' => WavFile::cart('Morning Sting', 'Station', 'Song', 'JINGLE')]);

        self::assertSame(ContentType::NotSong, new MusicianProfiler()->fromFile($path)->classification->type);
    }

    #[Test]
    public function it_splits_a_combined_broadcast_description(): void
    {
        $track = new MusicianProfiler()->fromFile($this->wav->create(['bext' => WavFile::bext('Nina Simone - Feeling Good')]));

        self::assertSame('Nina Simone', $track->artist);
        self::assertSame('Feeling Good', $track->title);
    }

    #[Test]
    public function it_falls_back_to_the_original_filename(): void
    {
        $track = new MusicianProfiler()->fromFile($this->wav->create(), 'Nina Simone - Feeling Good.wav');

        self::assertSame('Nina Simone', $track->artist);
        self::assertSame('Feeling Good', $track->title);
    }

    #[Test]
    #[TestWith(['Nina Simone - Feeling Good.wav', 'Nina Simone'])]
    #[TestWith(['Someone - Something Else.wav', null])]
    public function it_only_takes_the_artist_from_a_filename_about_the_same_track(string $filename, ?string $artist): void
    {
        $path = $this->wav->create(['LIST' => WavFile::info(['INAM' => 'Feeling Good'])]);
        $track = new MusicianProfiler()->fromFile($path, $filename);

        self::assertSame('Feeling Good', $track->title);
        self::assertSame($artist, $track->artist);
    }

    #[Test]
    public function it_profiles_text(): void
    {
        $track = new MusicianProfiler()->fromText('Santana', 'Smooth (feat. Rob Thomas) [Radio Edit]', ' Supernatural ');

        self::assertSame('Santana', $track->artist);
        self::assertSame('Smooth', $track->title);
        self::assertSame('Supernatural', $track->album);
        self::assertSame(['Rob Thomas'], $track->featuredArtists);
        self::assertSame('Santana feat. Rob Thomas', $track->displayArtist);
        self::assertSame('Smooth (Radio Edit)', $track->displayTitle);
        self::assertNull($track->file);
    }

    #[Test]
    public function it_lists_a_featured_artist_once(): void
    {
        $track = new MusicianProfiler()->fromText('Santana ft. Rob Thomas', 'Smooth (feat. rob thomas)');

        self::assertSame(['Rob Thomas'], $track->featuredArtists);
    }

    #[Test]
    public function it_lets_the_options_decide_how_to_display_a_track(): void
    {
        $text = ['Santana', 'Smooth (feat. Rob Thomas) (Radio Edit) (Remastered)'];

        $withTitle = new MusicianProfiler(new Options([VersionType::RadioEdit], FeaturedArtistPlacement::WithTitle))->fromText(...$text);
        self::assertSame('Santana', $withTitle->displayArtist);
        self::assertSame('Smooth feat. Rob Thomas (Remastered)', $withTitle->displayTitle);

        $hidden = new MusicianProfiler(new Options([], FeaturedArtistPlacement::Hidden))->fromText(...$text);
        self::assertSame('Santana', $hidden->displayArtist);
        self::assertSame('Smooth (Radio Edit) (Remastered)', $hidden->displayTitle);
    }

    #[Test]
    public function it_profiles_stream_text(): void
    {
        $track = new MusicianProfiler()->fromString('Beatles, The - Hey Jude (Remastered 2015)');

        self::assertSame('The Beatles', $track->displayArtist);
        self::assertSame('Hey Jude', $track->displayTitle);
    }

    #[Test]
    public function it_treats_text_without_a_dash_as_a_title(): void
    {
        $track = new MusicianProfiler()->fromString('Station Name');

        self::assertNull($track->artist);
        self::assertSame('Station Name', $track->title);
    }

    #[Test]
    #[TestWith(['', 'Title'])]
    #[TestWith(['Artist', '  '])]
    public function it_requires_an_artist_and_a_title(string $artist, string $title): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MusicianProfiler()->fromText($artist, $title);
    }
}
