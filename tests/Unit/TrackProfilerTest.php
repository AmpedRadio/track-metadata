<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit;

use AmpedRadio\TrackMetadata\Config\FeaturedArtistPlacement;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Download\FileDownloaderInterface;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Tests\WavFile;
use AmpedRadio\TrackMetadata\TrackProfiler;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TrackProfilerTest extends TestCase
{
    private WavFile $wav;

    #[Override]
    protected function setUp(): void
    {
        $this->wav = new WavFile();
    }

    #[Override]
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
        $track = new TrackProfiler()->fromFile(__DIR__ . '/../fixtures/' . $name);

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
        $track = new TrackProfiler()->fromFile($this->wav->create([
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
            $track = new TrackProfiler()->fromFile($this->wav->create($chunks));

            self::assertSame('Björk', $track->artist);
            self::assertSame('Señal', $track->title);
        }
    }

    #[Test]
    public function it_recognises_a_jingle(): void
    {
        $path = $this->wav->create(['cart' => WavFile::cart('Morning Sting', 'Station', 'Song', 'JINGLE')]);

        self::assertSame(ContentType::NotSong, new TrackProfiler()->fromFile($path)->classification->type);
    }

    #[Test]
    public function it_splits_a_combined_broadcast_description(): void
    {
        $track = new TrackProfiler()->fromFile($this->wav->create(['bext' => WavFile::bext('Nina Simone - Feeling Good')]));

        self::assertSame('Nina Simone', $track->artist);
        self::assertSame('Feeling Good', $track->title);
    }

    #[Test]
    public function it_falls_back_to_the_original_filename(): void
    {
        $track = new TrackProfiler()->fromFile($this->wav->create(), 'Nina Simone - Feeling Good.wav');

        self::assertSame('Nina Simone', $track->artist);
        self::assertSame('Feeling Good', $track->title);
    }

    #[Test]
    #[TestWith(['Nina Simone - Feeling Good.wav', 'Nina Simone'])]
    #[TestWith(['Someone - Something Else.wav', null])]
    public function it_only_takes_the_artist_from_a_filename_about_the_same_track(string $filename, ?string $artist): void
    {
        $path = $this->wav->create(['LIST' => WavFile::info(['INAM' => 'Feeling Good'])]);
        $track = new TrackProfiler()->fromFile($path, $filename);

        self::assertSame('Feeling Good', $track->title);
        self::assertSame($artist, $track->artist);
    }

    #[Test]
    public function it_profiles_a_downloaded_file_and_deletes_it(): void
    {
        $downloader = new class implements FileDownloaderInterface {
            public string $path = '';

            #[Override]
            public function download(string $url, string $path): void
            {
                $this->path = $path;
                str_contains($url, 'bad') ? file_put_contents($path, 'not audio') : new WavFile()->create(path: $path);
            }
        };
        $profiler = new TrackProfiler(downloader: $downloader);
        $track = $profiler->fromUrl('https://example.com/Nina%20Simone%20-%20Feeling%20Good.wav?token=1');

        self::assertSame('Nina Simone', $track->artist);
        self::assertSame('Feeling Good', $track->title);
        self::assertFileDoesNotExist($downloader->path);

        try {
            $profiler->fromUrl('https://example.com/bad.mp3');
            self::fail('Expected the file to be refused.');
        } catch (UnreadableFileException) {
            self::assertFileDoesNotExist($downloader->path);
        }
    }

    #[Test]
    public function it_fetches_from_no_host_by_default(): void
    {
        $this->expectException(UrlNotAllowedException::class);

        new TrackProfiler()->fromUrl('http://localhost/song.mp3');
    }

    #[Test]
    public function it_keeps_details_that_are_known_with_the_text(): void
    {
        $track = new TrackProfiler()->fromText('A', 'B', duration: 181.0, year: 1967, label: 'Elastic Cat', isrc: 'USABC9912345');

        self::assertSame([181.0, 1967, 'Elastic Cat', 'USABC9912345'], [$track->duration, $track->year, $track->label, $track->isrc]);
        self::assertNull(new TrackProfiler()->fromText('A', 'B', duration: 0.0)->duration);
    }

    #[Test]
    public function it_only_keeps_valid_isrcs(): void
    {
        self::assertSame('USRC17607839', new TrackProfiler()->fromText('A', 'B', isrc: 'us-rc1-76-07839')->isrc);
        self::assertNull(new TrackProfiler()->fromText('A', 'B', isrc: 'x OR artist:y')->isrc);
    }

    #[Test]
    public function it_recognizes_station_ids_in_text(): void
    {
        $profiler = new TrackProfiler();

        self::assertSame(ContentType::NotSong, $profiler->fromString('Radio Artifact - Scott basic Station ID')->classification->type);
        self::assertSame(ContentType::NotSong, $profiler->fromString('LEGAL ID 2')->classification->type);
        self::assertSame(ContentType::Unknown, $profiler->fromString('Bobby Helms - Jingle Bell Rock')->classification->type);
        self::assertSame(ContentType::Unknown, $profiler->fromText('Pop Station', 'Ideal')->classification->type);
    }

    #[Test]
    public function it_profiles_text(): void
    {
        $track = new TrackProfiler()->fromText('Santana', 'Smooth (feat. Rob Thomas) [Radio Edit]', ' Supernatural ');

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
        $track = new TrackProfiler()->fromText('Santana ft. Rob Thomas', 'Smooth (feat. rob thomas)');

        self::assertSame(['Rob Thomas'], $track->featuredArtists);
    }

    #[Test]
    public function it_lets_the_config_decide_how_to_display_a_track(): void
    {
        $text = ['Santana', 'Smooth (feat. Rob Thomas) (Radio Edit) (Remastered)'];

        $withTitle = new TrackProfiler(new ProfilerConfig(
            hiddenVersions: [VersionType::RadioEdit],
            featuredArtistPlacement: FeaturedArtistPlacement::WithTitle,
        ))->fromText(...$text);
        self::assertSame('Santana', $withTitle->displayArtist);
        self::assertSame('Smooth feat. Rob Thomas (Remastered)', $withTitle->displayTitle);

        $hidden = new TrackProfiler(new ProfilerConfig(
            hiddenVersions: [],
            featuredArtistPlacement: FeaturedArtistPlacement::Hidden,
        ))->fromText(...$text);
        self::assertSame('Santana', $hidden->displayArtist);
        self::assertSame('Smooth (Radio Edit) (Remastered)', $hidden->displayTitle);
    }

    #[Test]
    public function it_keeps_the_other_defaults_when_one_setting_changes(): void
    {
        $config = new ProfilerConfig(featuredArtistPlacement: FeaturedArtistPlacement::Hidden);
        $track = new TrackProfiler($config)->fromText('Santana', 'Smooth (feat. Rob Thomas) (Remastered)');

        self::assertSame('Santana', $track->displayArtist);
        self::assertSame('Smooth', $track->displayTitle);
    }

    #[Test]
    public function it_returns_embedded_artwork_when_configured(): void
    {
        $path = __DIR__ . '/../fixtures/cover.flac';

        self::assertSame([], new TrackProfiler()->fromFile($path)->file?->artwork);
        self::assertCount(1, new TrackProfiler(new ProfilerConfig(includeEmbeddedArtwork: true))->fromFile($path)->file->artwork ?? []);
    }

    #[Test]
    public function it_profiles_stream_text(): void
    {
        $track = new TrackProfiler()->fromString('Beatles, The - Hey Jude (Remastered 2015)');

        self::assertSame('The Beatles', $track->displayArtist);
        self::assertSame('Hey Jude', $track->displayTitle);
    }

    #[Test]
    public function it_treats_text_without_a_dash_as_a_title(): void
    {
        $track = new TrackProfiler()->fromString('Station Name');

        self::assertNull($track->artist);
        self::assertSame('Station Name', $track->title);
    }

    #[Test]
    #[TestWith(['', 'Title'])]
    #[TestWith(['Artist', '  '])]
    public function it_requires_an_artist_and_a_title(string $artist, string $title): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TrackProfiler()->fromText($artist, $title);
    }
    #[Test]
    public function it_reads_text_in_the_older_windows_encoding(): void
    {
        $track = new TrackProfiler()->fromString("Beyonc\xe9 - D\xe9j\xe0 Vu");

        self::assertSame(['Beyoncé', 'Déjà Vu', 'Beyoncé'], [$track->artist, $track->title, $track->originalArtist]);
        self::assertSame('Beyoncé', new TrackProfiler()->fromText("Beyonc\xe9", 'Halo')->originalArtist);
        self::assertSame('Beyoncé - Déj?', new TrackProfiler()->fromString("Beyoncé - Déj\xc3")->artist . ' - ' . new TrackProfiler()->fromString("Beyoncé - Déj\xc3")->title);
    }

    #[Test]
    #[TestWith(["Caf\xe9 FM Station ID", 'x'])]
    #[TestWith(['KXYZ', 'Station  ID'])]
    public function it_recognizes_station_ids_in_untidy_text(string $artist, string $title): void
    {
        self::assertSame(ContentType::NotSong, new TrackProfiler()->fromText($artist, $title)->classification->type);
    }

    #[Test]
    #[TestWith(['Santana - Smooth (Remix)'])]
    #[TestWith(['Santana - Smooth - Remix'])]
    public function it_finds_the_artist_in_a_title_with_a_version(string $title): void
    {
        $path = $this->wav->create(['LIST' => WavFile::info(['INAM' => $title])]);
        $track = new TrackProfiler()->fromFile($path, 'cut 1234.wav');

        self::assertSame(['Santana', 'Smooth', 'Smooth (Remix)'], [$track->artist, $track->title, $track->displayTitle]);
    }

    #[Test]
    public function it_does_not_take_a_version_label_for_the_title(): void
    {
        $path = $this->wav->create(['LIST' => WavFile::info(['INAM' => 'Smooth - Live'])]);
        $track = new TrackProfiler()->fromFile($path, 'Santana - Smooth - Live.wav');

        self::assertSame(['Santana', 'Smooth', 'Smooth (Live)'], [$track->artist, $track->title, $track->displayTitle]);
    }

}
