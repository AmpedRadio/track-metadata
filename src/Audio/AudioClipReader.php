<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;

/**
 * Takes a short piece from the middle of an audio file, so that a whole song does not have to be sent.
 *
 * The middle is used because radio files often have talking or silence at the ends. Nothing is decoded, so no
 * other software is needed: MP3, MP2, AAC, FLAC, WAV and AIFF files can be cut as they are. Files of other
 * formats are used whole, as long as they are small enough.
 */
final readonly class AudioClipReader
{
    /** Damaged files can claim endless parts, or very large ones. */
    private const int MOST_CHUNKS = 1000;

    private const int LARGEST_HEADER = 65_536;

    /** The extra "ds64" chunk of a large WAV file has the real size. The sound then runs to the end, near enough. */
    private const int SIZE_ELSEWHERE = 0xFFFFFFFF;

    /** The kinds of AIFF-C sound that are not compressed. */
    private const array PLAIN_AIFF = ['NONE', 'sowt', 'twos'];

    /**
     * @param int $maxSize In bytes.
     *
     * @return AudioClip|null Null when the file is too large and cannot be cut.
     *
     * @throws UnreadableFileException when the file cannot be opened
     */
    public function read(string $path, AudioFile $audio, float $seconds, int $maxSize): ?AudioClip
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            throw new UnreadableFileException("File does not exist or is not readable: {$path}");
        }

        try {
            $size = fstat($file)['size'] ?? 0;
            $isShort = $audio->duration === null || $audio->duration <= $seconds;
            $content = $isShort ? null : match ($audio->format) {
                AudioFormat::Mp3, AudioFormat::Mp2, AudioFormat::Aac => $this->cutFrames($file, $size, $audio->duration, $seconds, $maxSize),
                AudioFormat::Flac => $this->cutFlac($file, $size, $audio->duration, $seconds, $maxSize),
                AudioFormat::Wav => $this->cutWav($file, $size, $audio->duration, $seconds, $maxSize),
                AudioFormat::Aiff => $this->cutAiff($file, $size, $audio->duration, $seconds, $maxSize),
                default => null,
            };

            if ($content === null && $size <= $maxSize) {
                $content = $this->bytes($file, 0, $size);
            }
        } finally {
            fclose($file);
        }

        return $content === null || $content === '' ? null : new AudioClip("clip.{$this->extension($audio->format)}", $content);
    }

    /**
     * Players find the start of the next frame by themselves, so any piece will do.
     *
     * @param resource $file
     */
    private function cutFrames($file, int $size, float $duration, float $seconds, int $maxSize): string
    {
        $start = $this->id3Size($file);
        $length = min((int) (($size - $start) / $duration * $seconds), $maxSize);

        return $this->bytes($file, $start + intdiv($size - $start - $length, 2), $length);
    }

    /**
     * Keeps the block that describes the sound, and leaves out the others.
     *
     * @param resource $file
     */
    private function cutFlac($file, int $size, float $duration, float $seconds, int $maxSize): ?string
    {
        $position = $this->id3Size($file);

        if ($this->bytes($file, $position, 4) !== 'fLaC') {
            return null;
        }

        $description = $this->bytes($file, $position + 8, 34);
        $position += 4;

        for ($count = 0; $count < self::MOST_CHUNKS; $count++) {
            $header = $this->bytes($file, $position, 4);
            $position += 4 + $this->integer('N', "\0" . substr($header, 1));

            if ($header === '' || ord($header[0]) >= 128) {
                break;
            }
        }

        if (strlen($description) !== 34 || $position >= $size) {
            return null;
        }

        // The number of samples and the checksum belong to the whole song. Zero means unknown.
        $description = substr($description, 0, 13) . chr(ord($description[13]) & 0xF0) . str_repeat("\0", 20);
        $start = 'fLaC' . "\x80\0\0\x22" . $description;
        $length = min((int) (($size - $position) / $duration * $seconds), $maxSize - strlen($start));
        $sound = $this->bytes($file, $position + intdiv($size - $position - $length, 2), $length);

        // Every frame starts with these bytes.
        return preg_match('/\xFF[\xF8\xF9]/', $sound, $match, PREG_OFFSET_CAPTURE) === 1
            ? $start . substr($sound, $match[0][1])
            : null;
    }

    /**
     * @param resource $file
     */
    private function cutWav($file, int $size, float $duration, float $seconds, int $maxSize): ?string
    {
        $chunks = $this->chunks($file, $size, 'V');
        $format = isset($chunks['fmt ']) ? $this->bytes($file, $chunks['fmt '][0], min($chunks['fmt '][1], self::LARGEST_HEADER)) : '';
        $sound = $this->middle(
            $file,
            $chunks['data'] ?? [0, 0],
            wanted: (int) (($chunks['data'][1] ?? 0) / $duration * $seconds),
            blockSize: $this->integer('v', substr($format, 12, 2)),
            maxSize: $maxSize - strlen($format) - 100,
        );

        if ($sound === null) {
            return null;
        }

        $body = 'WAVE' . $this->chunk('V', 'fmt ', $format) . $this->chunk('V', 'data', $sound);

        return $this->chunk('V', 'RIFF', $body);
    }

    /**
     * @param resource $file
     */
    private function cutAiff($file, int $size, float $duration, float $seconds, int $maxSize): ?string
    {
        $chunks = $this->chunks($file, $size, 'N');
        $format = isset($chunks['COMM']) ? $this->bytes($file, $chunks['COMM'][0], min($chunks['COMM'][1], self::LARGEST_HEADER)) : '';
        $kind = $this->bytes($file, 8, 4);

        if ($kind === 'AIFC' && ! in_array(substr($format, 18, 4), self::PLAIN_AIFF, true)) {
            return null;
        }

        $blockSize = $this->integer('n', $format) * intdiv($this->integer('n', substr($format, 6, 2)) + 7, 8);
        [$start, $length] = $chunks['SSND'] ?? [0, 0];
        $sound = $this->middle(
            $file,
            // The sound comes after two numbers that are nearly always zero.
            [$start + 8, max(0, $length - 8)],
            wanted: (int) ($length / $duration * $seconds),
            blockSize: $blockSize,
            maxSize: $maxSize - strlen($format) - 100,
        );

        if ($sound === null) {
            return null;
        }

        $format = substr_replace($format, pack('N', intdiv(strlen($sound), $blockSize)), 2, 4);
        $version = $kind === 'AIFC' ? $this->chunk('N', 'FVER', "\xA2\x80\x51\x40") : '';
        $body = $kind . $version . $this->chunk('N', 'COMM', $format) . $this->chunk('N', 'SSND', str_repeat("\0", 8) . $sound);

        return $this->chunk('N', 'FORM', $body);
    }

    /**
     * Starts and ends between samples, or the sound would turn into noise.
     *
     * @param resource $file
     * @param array{int, int} $sound The position and size of all the sound.
     */
    private function middle($file, array $sound, int $wanted, int $blockSize, int $maxSize): ?string
    {
        [$start, $size] = $sound;

        if ($blockSize < 1) {
            return null;
        }

        $length = min($wanted, $size, $maxSize);
        $length -= $length % $blockSize;
        $skipped = intdiv($size - $length, 2);

        return $length < 1 ? null : $this->bytes($file, $start + $skipped - $skipped % $blockSize, $length);
    }

    /**
     * WAV and AIFF files are lists of named parts. The first one of each name counts.
     *
     * @param resource $file
     * @param 'N'|'V' $order How the sizes are written.
     *
     * @return array<string, array{int, int}> The position and size of each part.
     */
    private function chunks($file, int $fileSize, string $order): array
    {
        $chunks = [];
        $position = 12;

        for ($count = 0; $count < self::MOST_CHUNKS && $position + 8 <= $fileSize; $count++) {
            $header = $this->bytes($file, $position, 8);
            $position += 8;
            $size = $this->integer($order, substr($header, 4));
            $chunks[substr($header, 0, 4)] ??= [$position, min($size, $fileSize - $position)];

            if ($size === self::SIZE_ELSEWHERE) {
                break;
            }

            $position += $size + $size % 2;
        }

        return $chunks;
    }

    /**
     * @param 'N'|'V' $order
     */
    private function chunk(string $order, string $name, string $content): string
    {
        return $name . pack($order, strlen($content)) . $content . (strlen($content) % 2 === 1 ? "\0" : '');
    }

    /**
     * The size of a tag at the start of the file, which can hold a large cover.
     *
     * @param resource $file
     */
    private function id3Size($file): int
    {
        $header = $this->bytes($file, 0, 10);

        if (strlen($header) < 10 || ! str_starts_with($header, 'ID3')) {
            return 0;
        }

        $size = 10;

        foreach ([6 => 21, 7 => 14, 8 => 7, 9 => 0] as $index => $shift) {
            $size += (ord($header[$index]) & 127) << $shift;
        }

        return min($size, fstat($file)['size'] ?? 0);
    }

    /**
     * @param resource $file
     */
    private function bytes($file, int $position, int $length): string
    {
        return $length < 1 || fseek($file, $position) !== 0 ? '' : (string) stream_get_contents($file, $length);
    }

    /**
     * @param 'N'|'V'|'n'|'v' $format For 4 or 2 bytes. Too few bytes give zero.
     */
    private function integer(string $format, string $bytes): int
    {
        $value = strlen($bytes) < (in_array($format, ['n', 'v'], true) ? 2 : 4) ? false : unpack($format, $bytes);

        return is_array($value) && is_int($value[1] ?? null) ? $value[1] : 0;
    }

    private function extension(AudioFormat $format): string
    {
        return match ($format) {
            AudioFormat::OggVorbis => 'ogg',
            AudioFormat::OggFlac => 'oga',
            default => $format->value,
        };
    }
}
