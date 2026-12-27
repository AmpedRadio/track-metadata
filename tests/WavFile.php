<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests;

/**
 * Builds small WAV files with radio metadata, which ffmpeg cannot write.
 */
final class WavFile
{
    /** @var list<string> */
    private array $paths = [];

    /**
     * @param array<string, string> $chunks Chunk data by four-character chunk name.
     */
    public function create(array $chunks = [], ?string $path = null): string
    {
        $body = 'WAVE' . $this->chunk('fmt ', pack('vvVVvv', 1, 1, 8000, 16000, 2, 16));

        foreach ($chunks as $name => $data) {
            $body .= $this->chunk($name, $data);
        }

        $body .= $this->chunk('data', str_repeat("\0", 3200));
        $path ??= sys_get_temp_dir() . '/' . uniqid('profiler-', true) . '.wav';
        file_put_contents($path, 'RIFF' . pack('V', strlen($body)) . $body);

        return $this->paths[] = $path;
    }

    public static function cart(string $title, string $artist, string $category = '', string $classification = ''): string
    {
        $texts = [$title, $artist, 'CUT1', '', $category, $classification, ''];
        $data = '0101';

        foreach ($texts as $text) {
            $data .= str_pad($text, 64, "\0");
        }

        $data .= '2026-01-01' . '00:00:00' . '2030-12-31' . '23:59:59';
        $data .= str_repeat(str_pad('', 64, "\0"), 3);

        return $data . pack('V', 32768) . str_repeat("\0", 64 + 276 + 1024);
    }

    public static function bext(string $description): string
    {
        return str_pad($description, 256, "\0") . str_repeat("\0", 64) . '2026-01-01' . '00:00:00'
            . str_repeat("\0", 8) . pack('v', 1) . str_repeat("\0", 254);
    }

    /**
     * @param array<string, string> $tags
     */
    public static function info(array $tags): string
    {
        $data = 'INFO';

        foreach ($tags as $name => $value) {
            $value .= "\0";
            $data .= $name . pack('V', strlen($value)) . $value . (strlen($value) % 2 === 1 ? "\0" : '');
        }

        return $data;
    }

    public function cleanUp(): void
    {
        array_map(unlink(...), $this->paths);
        $this->paths = [];
    }

    private function chunk(string $name, string $data): string
    {
        return $name . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');
    }
}
