<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Audio;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Audio\GetId3AudioFileReader;
use AmpedRadio\TrackMetadata\Audio\WmaHeaderReader;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WmaHeaderReaderTest extends TestCase
{
    private const string FIXTURE = __DIR__ . '/../../fixtures/tone.wma';

    private const string PNG = "\x89PNG\r\n\x1A\n\0\0\0\x0DIHDR\0\0\0\x01\0\0\0\x01\x08\0\0\0\0\0\0\0\0";

    private const string DESCRIPTION = '3326b2758e66cf11a6d900aa0062ce6c';

    private const string EXTENDED_DESCRIPTION = '40a4d0d207e3d21197f000a0c95ea850';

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
    public function it_leaves_other_files_alone(): void
    {
        self::assertNull(new WmaHeaderReader()->read(__DIR__ . '/../../fixtures/tone.mp3'));
    }

    /**
     * An index can claim billions of entries, which getID3 would all make room for.
     */
    #[Test]
    public function it_leaves_out_the_sound_and_its_index(): void
    {
        $header = (string) new WmaHeaderReader()->read(self::FIXTURE);

        self::assertLessThanOrEqual(1002, strlen($header));
        self::assertSame(strlen($header), unpack('P', $header, 16)[1] ?? null);
        self::assertStringNotContainsString((string) hex2bin('3626b2758e66cf11a6d900aa0062ce6c'), $header);
    }

    #[Test]
    public function it_reads_covers(): void
    {
        $picture = "\x03" . pack('V', strlen(self::PNG)) . $this->utf16('image/png') . $this->utf16('') . self::PNG;
        $name = $this->utf16('WM/Picture');
        $small = pack('vv', 1, strlen($name)) . $name . pack('vv', 1, strlen($picture)) . $picture;
        $large = pack('vvvvvV', 1, 0, 0, strlen($name), 1, strlen($picture)) . $name . $picture;
        $library = $this->object('941c23449894d149a1411d134e457054', $large);
        $extension = hex2bin('11d2d3abbaa9cf118ee600c00c205365') . pack('vV', 6, strlen($library)) . $library;

        self::assertSame(self::PNG, $this->readWith($this->object(self::EXTENDED_DESCRIPTION, $small))->artwork[0]->data ?? null);
        self::assertSame(self::PNG, $this->readWith($this->object('b503bf5f2ea9cf118ee300c00c205365', $extension))->artwork[0]->data ?? null);
    }

    /**
     * getID3 would search forever for the end of the first text.
     */
    #[Test]
    public function it_leaves_out_pictures_that_are_cut_off(): void
    {
        $name = $this->utf16('WM/Picture');
        $fields = pack('vv', 1, strlen($name)) . $name . pack('vv', 1, 9) . "\x03\0\0\0\0i\0m\0";
        $file = $this->readWith($this->object(self::EXTENDED_DESCRIPTION, $fields));

        self::assertSame(AudioFormat::Wma, $file->format);
        self::assertFalse($file->hasArtwork);
    }

    #[Test]
    public function it_counts_the_fields_itself(): void
    {
        $name = $this->utf16('WM/Genre');
        $field = pack('v', strlen($name)) . $name . pack('vv', 0, 10) . $this->utf16('Rock');
        $header = $this->headerWith($this->object(self::EXTENDED_DESCRIPTION, pack('v', 65535) . $field));

        self::assertStringContainsString("\x01\0" . $field, $header);
        self::assertSame(['Rock'], $this->readWith($this->object(self::EXTENDED_DESCRIPTION, pack('v', 65535) . $field))->tags['asf']['genre'] ?? null);
    }

    #[Test]
    public function it_leaves_out_objects_with_sizes_that_do_not_fit(): void
    {
        $header = $this->headerWith($this->object(self::DESCRIPTION, pack('v5', 65535, 0, 0, 0, 0)));

        self::assertStringNotContainsString((string) hex2bin(self::DESCRIPTION), $header);
    }

    #[Test]
    #[TestWith([0])]
    #[TestWith([1_000_000_000])]
    #[TestWith([-1])]
    public function it_refuses_a_header_that_does_not_fit_in_the_file(int $size): void
    {
        file_put_contents($this->path, substr_replace((string) file_get_contents(self::FIXTURE), pack('P', $size), 16, 8));

        $this->expectException(UnreadableFileException::class);

        new WmaHeaderReader()->read($this->path);
    }

    private function headerWith(string $object): string
    {
        $this->write($object);

        return (string) new WmaHeaderReader()->read($this->path);
    }

    private function readWith(string $object): AudioFile
    {
        $this->write($object);

        return new GetId3AudioFileReader()->read($this->path, withArtwork: true);
    }

    /**
     * Writes a file with only the duration, the kind of stream and one other object.
     */
    private function write(string $object): void
    {
        $fixture = (string) file_get_contents(self::FIXTURE);
        $objects = substr($fixture, 30, 104) . substr($fixture, 788, 114) . $object;

        file_put_contents($this->path, substr($fixture, 0, 16) . pack('PV', 30 + strlen($objects), 3) . "\x01\x02" . $objects);
    }

    private function object(string $kind, string $content): string
    {
        return hex2bin($kind) . pack('P', 24 + strlen($content)) . $content;
    }

    private function utf16(string $text): string
    {
        return mb_convert_encoding($text, 'UTF-16LE', 'UTF-8') . "\0\0";
    }
}
