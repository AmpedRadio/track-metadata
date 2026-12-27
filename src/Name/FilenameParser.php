<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * Guesses the artist and title from a filename, for files without tags.
 *
 * It expects names such as "Artist - Title.mp3". Folders, the extension, underscores and a track number in
 * front are removed. Artists that are numbers, such as "311", are kept where possible.
 */
final readonly class FilenameParser
{
    public function __construct(
        private TrackNameParser $names = new TrackNameParser(),
    ) {}

    /**
     * Accepts a filename with or without its folders, using either kind of slash.
     */
    public function parse(string $filename): ArtistTitle
    {
        $name = pathinfo(str_replace('\\', '/', $filename), PATHINFO_FILENAME);
        $name = $this->withoutTrackNumber($this->names->tidy(str_replace('_', ' ', $name)));

        return $name === '' ? new ArtistTitle(artist: null, title: null) : $this->names->split($name);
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
