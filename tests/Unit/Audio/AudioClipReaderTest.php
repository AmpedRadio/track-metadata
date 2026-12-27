<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Audio;

use AmpedRadio\TrackMetadata\Audio\AudioClip;
use AmpedRadio\TrackMetadata\Audio\AudioClipReader;
use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Audio\GetId3AudioFileReader;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class AudioClipReaderTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../../fixtures/';

    private string $path = '';

    #[Override]
    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'track');
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->path);
    }

    #[Test]
    #[TestWith(['tone.wav', 'wav'])]
    #[TestWith(['tone.aiff', 'aiff'])]
    public function it_cuts_files_into_smaller_files_of_the_same_kind(string $name, string $extension): void
    {
        $clip = $this->clip(self::FIXTURES . $name, seconds: 0.1);
        file_put_contents($this->path, $clip->content ?? '');
        $file = new GetId3AudioFileReader()->read($this->path);

        self::assertSame("clip.{$extension}", $clip?->filename);
        self::assertLessThan(filesize(self::FIXTURES . $name), strlen($clip->content));
        self::assertSame($extension, $file->format->value);
        self::assertSame([], $file->tags);
    }

    #[Test]
    public function it_cuts_flac_files_at_the_start_of_a_frame(): void
    {
        $original = (string) file_get_contents(self::FIXTURES . 'tone.flac');
        $clip = $this->clip(self::FIXTURES . 'tone.flac', seconds: 0.15)->content ?? '';

        self::assertSame("fLaC\x80\0\0\x22" . substr($original, 8, 13), substr($clip, 0, 21));
        self::assertSame(str_repeat("\0", 20), substr($clip, 22, 20), 'The length and checksum of the whole song no longer apply.');
        self::assertMatchesRegularExpression('/^\xFF[\xF8\xF9]/', substr($clip, 42));
        self::assertStringContainsString(substr($clip, 42), $original);
    }

    #[Test]
    #[TestWith(['tone.wav'])]
    #[TestWith(['tone.aiff'])]
    public function it_keeps_the_length_that_was_asked_for(string $name): void
    {
        file_put_contents($this->path, $this->clip(self::FIXTURES . $name, seconds: 0.1)->content ?? '');

        self::assertEqualsWithDelta(0.1, new GetId3AudioFileReader()->read($this->path)->duration, 0.01);
    }

    #[Test]
    public function it_takes_the_middle_without_splitting_a_sample(): void
    {
        $sound = implode('', array_map(static fn(int $number): string => pack('v', $number), range(1, 1000)));
        $format = pack('vvVVvv', 1, 1, 100, 200, 2, 16);
        $body = 'WAVEfmt ' . pack('V', 16) . $format . 'data' . pack('V', strlen($sound)) . $sound;
        file_put_contents($this->path, 'RIFF' . pack('V', strlen($body)) . $body);
        $clip = new AudioClipReader()->read($this->path, new AudioFile(AudioFormat::Wav, 10.0), 1.0, 1_000_000);

        self::assertSame(substr($sound, 900, 200), substr($clip->content ?? '', 44));
    }

    #[Test]
    public function it_skips_covers_in_mp3_files(): void
    {
        $sound = str_repeat('0123456789', 100);
        file_put_contents($this->path, "ID3\x03\0\0\0\0\x07\x68" . str_repeat('x', 1000) . $sound);
        $clip = new AudioClipReader()->read($this->path, new AudioFile(AudioFormat::Mp3, 100.0), 10.0, 1_000_000);

        self::assertSame(substr($sound, 450, 100), $clip?->content);
    }

    #[Test]
    #[TestWith(['tone.mp3'])]
    #[TestWith(['tone.m4a'])]
    public function it_uses_short_files_whole(string $name): void
    {
        self::assertStringEqualsFile(self::FIXTURES . $name, $this->clip(self::FIXTURES . $name, seconds: 15.0)->content ?? '');
    }

    #[Test]
    public function it_never_makes_a_clip_over_the_limit(): void
    {
        self::assertLessThanOrEqual(1000, strlen($this->clip(self::FIXTURES . 'tone.wav', seconds: 0.1, maxSize: 1000)->content ?? ''));
        self::assertLessThanOrEqual(1000, strlen($this->clip(self::FIXTURES . 'tone.aiff', seconds: 0.1, maxSize: 1000)->content ?? ''));
        self::assertNull($this->clip(self::FIXTURES . 'tone.m4a', seconds: 0.1, maxSize: 1000));
    }

    #[Test]
    #[TestWith([AudioFormat::Flac])]
    #[TestWith([AudioFormat::Wav])]
    #[TestWith([AudioFormat::Aiff])]
    #[TestWith([AudioFormat::Mp3])]
    public function it_survives_files_that_are_damaged(AudioFormat $format): void
    {
        foreach (['', 'fLaC', 'RIFF', "FORM\0\0\0\0AIFFSSND\xFF\xFF\xFF\xFF", "ID3\x03\0\0\x7F\x7F\x7F\x7F", str_repeat("\xFF", 500)] as $content) {
            file_put_contents($this->path, $content);

            self::assertLessThanOrEqual(500, strlen(new AudioClipReader()->read($this->path, new AudioFile($format, 100.0), 10.0, 500)->content ?? ''));
        }
    }

    #[Test]
    public function it_refuses_missing_files(): void
    {
        $this->expectException(UnreadableFileException::class);

        new AudioClipReader()->read(self::FIXTURES . 'missing.mp3', new AudioFile(AudioFormat::Mp3, 1.0), 1.0, 1000);
    }

    private function clip(string $path, float $seconds, int $maxSize = 1_000_000): ?AudioClip
    {
        return new AudioClipReader()->read($path, new GetId3AudioFileReader()->read($path), $seconds, $maxSize);
    }
}
