<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Audio;

use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Audio\GetId3AudioFileReader;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UnsupportedFormatException;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class GetId3AudioFileReaderTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../fixtures/';

    /** @var list<string> */
    private array $files = [];

    #[Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
    }

    /**
     * @return iterable<string, array{string, AudioFormat, string}>
     */
    public static function formats(): iterable
    {
        yield 'MP3' => ['tone.mp3', AudioFormat::Mp3, 'id3v2'];
        yield 'AAC' => ['tone.aac', AudioFormat::Aac, 'id3v2'];
        yield 'FLAC in Ogg' => ['tone.oga', AudioFormat::OggFlac, 'vorbiscomment'];
        yield 'FLAC' => ['tone.flac', AudioFormat::Flac, 'vorbiscomment'];
        yield 'M4A' => ['tone.m4a', AudioFormat::M4a, 'quicktime'];
        yield 'M4A with a cover' => ['cover.m4a', AudioFormat::M4a, 'quicktime'];
        yield 'WAV' => ['tone.wav', AudioFormat::Wav, 'riff'];
        yield 'AIFF' => ['tone.aiff', AudioFormat::Aiff, 'id3v2'];
        yield 'Ogg Vorbis' => ['tone.ogg', AudioFormat::OggVorbis, 'vorbiscomment'];
        yield 'WMA' => ['tone.wma', AudioFormat::Wma, 'asf'];
        yield 'Opus' => ['tone.opus', AudioFormat::Opus, 'vorbiscomment'];
    }

    #[Test]
    #[DataProvider('formats')]
    public function it_reads_every_supported_format(string $name, AudioFormat $format, string $tagType): void
    {
        $file = new GetId3AudioFileReader()->read(self::FIXTURES . $name);

        self::assertSame($format, $file->format);

        if ($format === AudioFormat::Opus) {
            self::assertNull($file->duration, 'The length of very short Opus files is unknown.');
        } else {
            self::assertEqualsWithDelta(0.2, $file->duration, 0.1);
        }

        self::assertSame(['Señal (Remastered 2011)'], $file->tags[$tagType]['title'] ?? null);
        self::assertSame(['Björk Test'], $file->tags[$tagType]['artist'] ?? null);
    }

    #[Test]
    #[TestWith(['cover.flac'])]
    #[TestWith(['cover.m4a'])]
    public function it_returns_artwork_only_when_asked(string $name): void
    {
        $reader = new GetId3AudioFileReader();

        $without = $reader->read(self::FIXTURES . $name);
        self::assertTrue($without->hasArtwork);
        self::assertSame([], $without->artwork);

        $with = $reader->read(self::FIXTURES . $name, withArtwork: true);
        self::assertCount(1, $with->artwork);
        self::assertSame('image/png', $with->artwork[0]->mimeType);
        self::assertStringStartsWith("\x89PNG", $with->artwork[0]->data);
    }

    #[Test]
    public function it_reads_mp2_files_without_tags(): void
    {
        $file = new GetId3AudioFileReader()->read(self::FIXTURES . 'tone.mp2');

        self::assertSame(AudioFormat::Mp2, $file->format);
        self::assertEqualsWithDelta(0.2, $file->duration, 0.1);
        self::assertSame([], $file->tags);
    }

    #[Test]
    public function it_finds_musicbrainz_ids_in_id3_tags(): void
    {
        $frames = $this->id3Frame('TIT2', "\x03Song")
            . $this->id3Frame('UFID', "http://example.com\0other")
            . $this->id3Frame('UFID', "http://musicbrainz.org\0recording")
            . $this->id3Frame('TXXX', "\x03MusicBrainz Album Id\0album")
            . $this->id3Frame('TXXX', "\x03Mood\0calm");
        $path = $this->file("ID3\x04\0\0" . $this->id3Size($frames) . $frames . file_get_contents(self::FIXTURES . 'tone.mp2'));
        $tags = new GetId3AudioFileReader()->read($path)->tags['id3v2'] ?? [];

        self::assertSame(['Song'], $tags['title'] ?? null);
        self::assertSame(['recording'], $tags['musicbrainz recording id'] ?? null);
        self::assertSame(['album'], $tags['musicbrainz album id'] ?? null);
        self::assertArrayNotHasKey('mood', $tags);
    }

    #[Test]
    public function it_finds_codes_in_wma_files(): void
    {
        $tags = new GetId3AudioFileReader()->read(self::FIXTURES . 'tone.wma')->tags['asf'] ?? [];

        self::assertSame(['USABC9912345'], $tags['isrc'] ?? null);
        self::assertSame(['11111111-1111-4111-8111-111111111111'], $tags['musicbrainz track id'] ?? null);
    }

    #[Test]
    public function it_reports_missing_artwork(): void
    {
        self::assertFalse(new GetId3AudioFileReader()->read(self::FIXTURES . 'tone.flac')->hasArtwork);
    }

    #[Test]
    #[TestWith(['video.mp4'])]
    #[TestWith(['video.wmv'])]
    public function it_rejects_video(string $name): void
    {
        $this->expectException(UnsupportedFormatException::class);

        new GetId3AudioFileReader()->read(self::FIXTURES . $name);
    }

    #[Test]
    public function it_rejects_files_that_are_not_audio(): void
    {
        $this->expectException(UnreadableFileException::class);

        new GetId3AudioFileReader()->read(self::FIXTURES . 'generate.sh');
    }

    #[Test]
    public function it_repairs_the_names_of_tags(): void
    {
        $comment = "K\xE4y=value";
        $comments = pack('VVV', 0, 1, strlen($comment)) . $comment;
        $flac = (string) file_get_contents(self::FIXTURES . 'tone.flac');
        // The first block describes the sound, and always has the same size.
        $path = $this->file(substr($flac, 0, 42) . "\x84" . substr(pack('N', strlen($comments)), 1) . $comments);

        self::assertSame(['käy' => ['value']], new GetId3AudioFileReader()->read($path)->tags['vorbiscomment'] ?? null);
    }

    #[Test]
    #[TestWith(["\x1A\x45\xDF\xA3", 'matroska'])]
    #[TestWith(['FWS', 'swf'])]
    #[TestWith(["PK\x03\x04", 'zip'])]
    public function it_refuses_other_formats_before_they_are_read(string $start, string $format): void
    {
        $path = $this->file($start . str_repeat("\0", 100));

        $this->expectException(UnsupportedFormatException::class);
        $this->expectExceptionMessageIsOrContains("\"{$format}\"");

        new GetId3AudioFileReader()->read($path);
    }

    #[Test]
    public function it_refuses_windows_media_hidden_behind_another_tag(): void
    {
        $path = $this->file("ID3\x03\0\0\0\0\0\0" . file_get_contents(self::FIXTURES . 'tone.wma'));

        $this->expectException(UnsupportedFormatException::class);

        new GetId3AudioFileReader()->read($path);
    }

    #[Test]
    public function it_rejects_missing_files(): void
    {
        $this->expectException(UnreadableFileException::class);
        $this->expectExceptionMessageIsOrContains('does not exist');

        new GetId3AudioFileReader()->read(self::FIXTURES . 'missing.mp3');
    }

    #[Test]
    #[TestWith(['https://example.com/song.mp3'])]
    #[TestWith(['ftp://example.com/song.mp3'])]
    #[TestWith(['file:///etc/hosts'])]
    #[TestWith(['phar://archive.phar/song.mp3'])]
    public function it_only_reads_local_paths(string $path): void
    {
        $this->expectException(UnreadableFileException::class);
        $this->expectExceptionMessageIsOrContains('Only local files');

        new GetId3AudioFileReader()->read($path);
    }

    private function file(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'track');
        $this->files[] = $path;
        file_put_contents($path, $content);

        return $path;
    }

    private function id3Frame(string $name, string $data): string
    {
        return $name . $this->id3Size($data) . "\0\0" . $data;
    }

    /**
     * ID3 only uses seven bits of each byte.
     */
    private function id3Size(string $data): string
    {
        $size = strlen($data);

        return pack('C4', $size >> 21 & 127, $size >> 14 & 127, $size >> 7 & 127, $size & 127);
    }
}
