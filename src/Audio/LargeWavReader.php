<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;

/**
 * Reads the two kinds of WAV file that can be over 4 GB: RF64 (EBU Tech 3306) and BW64 (ITU-R BS.2088).
 *
 * getID3 cannot open these. They are ordinary WAV files, except that the real size of the sound is stored in an
 * extra "ds64" chunk. This copies the chunks with tags into a small ordinary WAV file that getID3 can read, and
 * works out the duration itself. The sound is skipped, so a large file takes no longer than a small one.
 */
final readonly class LargeWavReader
{
    private const array KINDS = ['RF64', 'BW64'];

    /** The format, and the chunks that can hold tags. */
    private const array COPIED_CHUNKS = ['fmt ', 'bext', 'cart', 'LIST', 'id3 ', 'ID3 '];

    /** Stands for "see the ds64 chunk" where a size does not fit. */
    private const int SIZE_ELSEWHERE = 0xFFFFFFFF;

    /** Damaged files can claim endless chunks, or very large ones. */
    private const int MOST_CHUNKS = 1000;

    private const int MOST_BYTES = 32 * 1024 * 1024;

    /**
     * Returns null when the file is not one of these kinds.
     *
     * @throws UnreadableFileException when the file cannot be opened
     */
    public function read(string $path): ?LargeWav
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            throw new UnreadableFileException("File does not exist or is not readable: {$path}");
        }

        try {
            $start = (string) fread($file, 12);

            return in_array(substr($start, 0, 4), self::KINDS, true) && substr($start, 8) === 'WAVE'
                ? $this->readChunks($file, fileSize: fstat($file)['size'] ?? 0)
                : null;
        } finally {
            fclose($file);
        }
    }

    /**
     * @param resource $file Placed at the first chunk.
     */
    private function readChunks($file, int $fileSize): LargeWav
    {
        $copied = '';
        $soundSize = 0;
        $bytesPerSecond = 0;
        $position = 12;

        for ($count = 0; $count < self::MOST_CHUNKS && $position + 8 <= $fileSize; $count++) {
            fseek($file, $position);
            $name = (string) fread($file, 4);
            $size = $this->integer('V', (string) fread($file, 4));
            $position += 8;

            if ($name === 'ds64') {
                $soundSize = $this->integer('P', substr((string) fread($file, 16), 8));
            } elseif ($name === 'data') {
                // The file can be cut off, or claim a size that makes no sense.
                $size = $size === self::SIZE_ELSEWHERE ? $soundSize : $size;
                $soundSize = $size < 0 ? $fileSize - $position : min($size, $fileSize - $position);
                $size = $soundSize;
            } elseif ($size > 0 && in_array($name, self::COPIED_CHUNKS, true) && strlen($copied) + $size <= self::MOST_BYTES) {
                $content = (string) fread($file, $size);
                $copied .= $this->chunk($name, $content);

                if ($name === 'fmt ') {
                    $bytesPerSecond = $this->integer('V', substr($content, 8, 4));
                }
            }

            // Chunks start at even positions.
            $position += $size + $size % 2;
        }

        return new LargeWav(
            header: $this->chunk('RIFF', 'WAVE' . $copied . $this->chunk('data', '')),
            duration: $soundSize > 0 && $bytesPerSecond > 0 ? $soundSize / $bytesPerSecond : null,
        );
    }

    private function chunk(string $name, string $content): string
    {
        return $name . pack('V', strlen($content)) . $content . (strlen($content) % 2 === 1 ? "\0" : '');
    }

    /**
     * @param 'P'|'V' $format For 8 or 4 bytes. Too few bytes give zero.
     */
    private function integer(string $format, string $bytes): int
    {
        $value = strlen($bytes) < ($format === 'P' ? 8 : 4) ? false : unpack($format, $bytes);

        return is_array($value) && is_int($value[1] ?? null) ? $value[1] : 0;
    }
}
