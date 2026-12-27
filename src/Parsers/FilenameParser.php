<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Parsers;

final readonly class FilenameParser
{
    public function __construct(
        private TrackNameParser $names = new TrackNameParser(),
    ) {}

    /**
     * @return array{artist: string|null, title: string|null}
     */
    public function parse(string $filename): array
    {
        $name = pathinfo(str_replace('\\', '/', $filename), PATHINFO_FILENAME);
        $name = $this->withoutTrackNumber($this->names->tidy(str_replace('_', ' ', $name)));

        return $name === '' ? ['artist' => null, 'title' => null] : $this->names->split($name);
    }

    /**
     * Artists can be numbers too: "311 - Down" and "50 Cent - In Da Club" keep theirs.
     */
    private function withoutTrackNumber(string $name): string
    {
        $patterns = [
            '/^\d{1,3}\.\s+(?=\S)/u',
            '/^\d{1,2}\s+-\s+(?=\S)/u',
            '/^\d{3}\s+-\s+(?=\S.*\s-\s)/u',
            '/^0\d\s+(?=\S)/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $name) === 1) {
                return preg_replace($pattern, '', $name) ?? $name;
            }
        }

        return $name;
    }
}
