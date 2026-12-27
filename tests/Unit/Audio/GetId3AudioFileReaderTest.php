<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Audio;

use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Audio\GetId3AudioFileReader;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UnsupportedFormatException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class GetId3AudioFileReaderTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../fixtures/';

    /**
     * @return iterable<string, array{string, AudioFormat, string}>
     */
    public static function formats(): iterable
    {
        yield 'MP3' => ['tone.mp3', AudioFormat::Mp3, 'id3v2'];
        yield 'FLAC' => ['tone.flac', AudioFormat::Flac, 'vorbiscomment'];
        yield 'M4A' => ['tone.m4a', AudioFormat::M4a, 'quicktime'];
        yield 'M4A with a cover' => ['cover.m4a', AudioFormat::M4a, 'quicktime'];
        yield 'WAV' => ['tone.wav', AudioFormat::Wav, 'riff'];
        yield 'AIFF' => ['tone.aiff', AudioFormat::Aiff, 'id3v2'];
        yield 'Ogg Vorbis' => ['tone.ogg', AudioFormat::OggVorbis, 'vorbiscomment'];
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
    public function it_reports_missing_artwork(): void
    {
        self::assertFalse(new GetId3AudioFileReader()->read(self::FIXTURES . 'tone.flac')->hasArtwork);
    }

    #[Test]
    public function it_rejects_video(): void
    {
        $this->expectException(UnsupportedFormatException::class);

        new GetId3AudioFileReader()->read(self::FIXTURES . 'video.mp4');
    }

    #[Test]
    public function it_rejects_files_that_are_not_audio(): void
    {
        $this->expectException(UnreadableFileException::class);

        new GetId3AudioFileReader()->read(self::FIXTURES . 'generate.sh');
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
}
