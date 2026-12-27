<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Audio;

use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Audio\GetId3AudioFileReader;
use AmpedRadio\TrackMetadata\Audio\LargeWavReader;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class LargeWavReaderTest extends TestCase
{
    private const int BYTES_PER_SECOND = 1000;

    private const int SIZE_ELSEWHERE = 0xFFFFFFFF;

    private string $path;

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
    #[TestWith(['RF64'])]
    #[TestWith(['BW64'])]
    public function it_reads_tags_on_both_sides_of_the_sound(string $kind): void
    {
        $info = 'INFO' . $this->chunk('INAM', 'Señal') . $this->chunk('IART', 'Björk Test');
        $cart = '0101' . str_pad('Cart Title', 64, "\0") . str_pad('Cart Artist', 64, "\0") . str_repeat("\0", 1920);
        $this->write($kind, $this->chunk('LIST', $info), sound: 3000, after: $this->chunk('cart', $cart));

        $file = new GetId3AudioFileReader()->read($this->path);

        self::assertSame(AudioFormat::Wav, $file->format);
        self::assertSame(3.0, $file->duration);
        self::assertContains('Señal', $file->tags['riff']['title'] ?? []);
        self::assertSame(['Cart Title'], $file->tags['cart']['title'] ?? null);
        self::assertSame(['Cart Artist'], $file->tags['cart']['artist'] ?? null);
    }

    #[Test]
    public function it_uses_the_size_of_the_sound_when_it_fits(): void
    {
        $this->write('RF64', sound: 2000, dataSize: 2000, largeSize: 0);

        self::assertSame(2.0, new LargeWavReader()->read($this->path)?->duration);
    }

    #[Test]
    #[TestWith([PHP_INT_MAX])]
    #[TestWith([-1])]
    public function it_does_not_believe_a_size_beyond_the_end_of_the_file(int $claimed): void
    {
        $this->write('RF64', sound: 2000, largeSize: $claimed);

        self::assertSame(2.0, new LargeWavReader()->read($this->path)?->duration);
    }

    #[Test]
    public function it_stops_reading_endless_chunks(): void
    {
        file_put_contents($this->path, "RF64\xFF\xFF\xFF\xFFWAVE" . str_repeat("\0", 1_000_000));

        self::assertNull(new LargeWavReader()->read($this->path)?->duration);
    }

    #[Test]
    public function it_refuses_a_file_without_sound(): void
    {
        file_put_contents($this->path, "RF64\xFF\xFF\xFF\xFFWAVE");

        $this->expectException(UnreadableFileException::class);

        new GetId3AudioFileReader()->read($this->path);
    }

    #[Test]
    public function it_leaves_ordinary_wav_files_alone(): void
    {
        self::assertNull(new LargeWavReader()->read(__DIR__ . '/../../fixtures/tone.wav'));
    }

    private function write(
        string $kind,
        string $before = '',
        int $sound = 0,
        string $after = '',
        int $dataSize = self::SIZE_ELSEWHERE,
        ?int $largeSize = null,
    ): void {
        $format = pack('vvVVvv', 1, 1, 1000, self::BYTES_PER_SECOND, 1, 8);

        file_put_contents($this->path, $kind . pack('V', self::SIZE_ELSEWHERE) . 'WAVE'
            . $this->chunk('ds64', pack('PPPV', 0, $largeSize ?? $sound, 0, 0))
            . $this->chunk('fmt ', $format)
            . $before
            . 'data' . pack('V', $dataSize) . str_repeat("\x80", $sound)
            . $after);
    }

    private function chunk(string $name, string $content): string
    {
        return $name . pack('V', strlen($content)) . $content . (strlen($content) % 2 === 1 ? "\0" : '');
    }
}
