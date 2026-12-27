<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;

/**
 * Makes a safe copy of the header of a Windows Media (ASF) file, for getID3 to read.
 *
 * getID3 trusts the sizes and counts in these files. A tiny file with a wrong one can use up all memory, or keep
 * it busy forever. This copies only the parts with tags, the duration and the kind of stream. It checks every size
 * and counts the fields itself. The sound and its index are left out, because nothing in them is needed.
 */
final readonly class WmaHeaderReader
{
    private const string HEADER = '3026b2758e66cf11a6d900aa0062ce6c';

    private const string FILE_PROPERTIES = 'a1dcab8c47a9cf118ee400c00c205365';

    private const string STREAM_PROPERTIES = '9107dcb7b7a9cf118ee600c00c205365';

    private const string DESCRIPTION = '3326b2758e66cf11a6d900aa0062ce6c';

    private const string EXTENDED_DESCRIPTION = '40a4d0d207e3d21197f000a0c95ea850';

    private const string EXTENSION = 'b503bf5f2ea9cf118ee300c00c205365';

    /** Inside the extension. Holds covers that are too large for the other tags. */
    private const string METADATA_LIBRARY = '941c23449894d149a1411d134e457054';

    /** Every object starts with its kind and size. */
    private const int OBJECT_START = 24;

    private const int MOST_OBJECTS = 1000;

    private const int MOST_BYTES = 32 * 1024 * 1024;

    /**
     * Returns null when the file is not a Windows Media file.
     *
     * @throws UnreadableFileException when the file cannot be opened, or its header is damaged or too large
     */
    public function read(string $path): ?string
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            throw new UnreadableFileException("File does not exist or is not readable: {$path}");
        }

        try {
            $start = (string) fread($file, 30);

            if (! str_starts_with($start, (string) hex2bin(self::HEADER))) {
                return null;
            }

            $size = $this->integer($start, at: 16, bytes: 8) - strlen($start);

            if ($size <= 0 || $size > min(self::MOST_BYTES, fstat($file)['size'] ?? 0)) {
                throw new UnreadableFileException("The Windows Media header is damaged or too large: {$path}");
            }

            return $this->copy((string) fread($file, $size));
        } finally {
            fclose($file);
        }
    }

    private function copy(string $objects): string
    {
        $copied = [];

        foreach ($this->objects($objects) as [$kind, $content]) {
            $checked = match ($kind) {
                self::FILE_PROPERTIES => strlen($content) === 80 ? $content : null,
                self::STREAM_PROPERTIES => $this->stream($content),
                self::DESCRIPTION => $this->description($content),
                self::EXTENDED_DESCRIPTION => $this->fields($content, startSize: 0),
                self::EXTENSION => $this->extension($content),
                default => null,
            };

            if ($checked !== null) {
                $copied[] = $this->object($kind, $checked);
            }
        }

        return $this->object(self::HEADER, pack('V', count($copied)) . "\x01\x02" . implode('', $copied));
    }

    /**
     * Stops at the first object with a size that does not fit.
     *
     * @return list<array{string, string}> The kind and the content of each object.
     */
    private function objects(string $bytes): array
    {
        $objects = [];
        $position = 0;

        while ($position + self::OBJECT_START <= strlen($bytes) && count($objects) < self::MOST_OBJECTS) {
            $size = $this->integer($bytes, at: $position + 16, bytes: 8);

            if ($size < self::OBJECT_START || $size > strlen($bytes) - $position) {
                break;
            }

            $objects[] = [
                bin2hex(substr($bytes, $position, 16)),
                substr($bytes, $position + self::OBJECT_START, $size - self::OBJECT_START),
            ];
            $position += $size;
        }

        return $objects;
    }

    private function object(string $kind, string $content): string
    {
        return hex2bin($kind) . pack('P', self::OBJECT_START + strlen($content)) . $content;
    }

    private function stream(string $content): ?string
    {
        $size = 54 + $this->integer($content, at: 40, bytes: 4) + $this->integer($content, at: 44, bytes: 4);

        return $size <= strlen($content) ? substr($content, 0, $size) : null;
    }

    /**
     * Five sizes, followed by the title, artist, copyright, comment and rating.
     */
    private function description(string $content): ?string
    {
        $size = 10;

        for ($field = 0; $field < 5; $field++) {
            $size += $this->integer($content, at: $field * 2, bytes: 2);
        }

        return $size <= strlen($content) ? substr($content, 0, $size) : null;
    }

    private function extension(string $content): ?string
    {
        foreach ($this->objects(substr($content, 22)) as [$kind, $library]) {
            if ($kind === self::METADATA_LIBRARY) {
                $library = $this->object($kind, $this->fields($library, startSize: 4));

                return substr($content, 0, 18) . pack('V', strlen($library)) . $library;
            }
        }

        return null;
    }

    /**
     * Copies the fields that are complete, with a new count in front of them.
     *
     * The two lists of fields differ in order, and in how large a value can be. In the library, a field starts with
     * a language and stream number, and both lengths come before the name.
     *
     * @param 0|4 $startSize The size of what comes before the length of the name.
     */
    private function fields(string $content, int $startSize): string
    {
        $isLibrary = $startSize > 0;
        $copied = '';
        $copiedCount = 0;
        $count = $this->integer($content, at: 0, bytes: 2);
        $position = 2;

        for ($index = 0; $index < $count; $index++) {
            $nameSize = $this->integer($content, at: $position + $startSize, bytes: 2);
            $typeAt = $position + $startSize + 2 + ($isLibrary ? 0 : $nameSize);
            $valueSize = $this->integer($content, at: $typeAt + 2, bytes: $isLibrary ? 4 : 2);
            $nameAt = $isLibrary ? $typeAt + 6 : $position + 2;
            $valueAt = $isLibrary ? $nameAt + $nameSize : $typeAt + 4;
            $end = $valueAt + $valueSize;

            if ($end > strlen($content)) {
                break;
            }

            if ($this->isSafe(substr($content, $nameAt, $nameSize), substr($content, $valueAt, $valueSize))) {
                $copied .= substr($content, $position, $end - $position);
                $copiedCount++;
            }

            $position = $end;
        }

        return pack('v', $copiedCount) . $copied;
    }

    private function isSafe(string $name, string $value): bool
    {
        $name = strtolower(str_replace("\0", '', $name));

        return match (true) {
            // A whole tag of another kind inside this one.
            str_contains($name, 'id3') => false,
            // The kind of picture and its size, then two texts that must end, and then the picture.
            str_contains($name, 'wm/picture') => preg_match('/^.{5}(?:(?!\0\0)..)*+\0\0(?:(?!\0\0)..)*+\0\0/s', $value) === 1,
            default => true,
        };
    }

    /**
     * Too few bytes give zero. So does a number that is too large for PHP.
     *
     * @param 2|4|8 $bytes
     */
    private function integer(string $content, int $at, int $bytes): int
    {
        $part = substr($content, $at, $bytes);
        $value = strlen($part) < $bytes ? false : unpack([2 => 'v', 4 => 'V', 8 => 'P'][$bytes], $part);
        $integer = is_array($value) ? $value[1] ?? null : null;

        return is_int($integer) ? max(0, $integer) : 0;
    }
}
