<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Parsers;

use Mavrck\MusicianProfiler\Data\ParsedName;
use Mavrck\MusicianProfiler\Data\TrackVersion;
use Mavrck\MusicianProfiler\Enums\VersionType;

/**
 * Splits artist and title text into the name itself and the extras around it.
 */
final readonly class TrackNameParser
{
    private const string FEATURED_IN_BRACKETS = '/\s*[(\[]\s*(?:feat\.?|ft\.?|featuring)\s+([^)\]]+)[)\]]/iu';

    /** "ft" needs its dot here, so that "Six Ft Under" is left alone. */
    private const string FEATURED_AT_END = '/\s+(?:feat\.?|ft\.|featuring)\s+([^(\[]+?)(?=\s*[(\[]|\s+-\s|$)/iu';

    private const string BRACKETED = '/\s*[(\[]([^()\[\]]+)[)\]]/u';

    private const string DASH_SUFFIX = '/^(.+)\s+-\s+(.+?)$/u';

    public function artist(string $text): ParsedName
    {
        [$name, $featured] = $this->takeFeaturedArtists($this->tidy($text));

        return new ParsedName($this->moveArticleToFront($name), $featured);
    }

    public function title(string $text): ParsedName
    {
        $original = $this->tidy($text);
        [$name, $featured] = $this->takeFeaturedArtists($original);
        $versions = [];

        $stripped = preg_replace_callback(self::BRACKETED, static function (array $match) use (&$versions): string {
            $label = trim($match[1]);
            $type = VersionType::fromLabel($label);

            if ($type === null) {
                return $match[0];
            }

            $versions[] = new TrackVersion($type, $label);

            return '';
        }, $name) ?? $name;

        while (preg_match(self::DASH_SUFFIX, $stripped, $match) === 1) {
            $type = VersionType::fromLabel($match[2]);

            if ($type === null) {
                break;
            }

            array_unshift($versions, new TrackVersion($type, $match[2]));
            $stripped = $match[1];
        }

        $stripped = $this->tidy($stripped);

        // A title that is nothing but a label, such as "(Live)", is the title.
        return $stripped === ''
            ? new ParsedName($original)
            : new ParsedName($stripped, $featured, $versions);
    }

    /**
     * Splits "Artist - Title" at the first dash.
     *
     * @return array{artist: string|null, title: string}
     */
    public function split(string $text): array
    {
        $parts = preg_split('/\s+[-\x{2013}\x{2014}]\s+/u', $this->tidy($text), 2);

        return $parts !== false && count($parts) === 2 && $parts[0] !== '' && $parts[1] !== ''
            ? ['artist' => $parts[0], 'title' => $parts[1]]
            : ['artist' => null, 'title' => $this->tidy($text)];
    }

    public function tidy(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');

        return mb_trim(preg_replace('/[\s\x{00}]+/u', ' ', $text) ?? $text);
    }

    /**
     * @return array{string, list<string>}
     */
    private function takeFeaturedArtists(string $text): array
    {
        $featured = [];
        $name = $text;

        foreach ([self::FEATURED_IN_BRACKETS, self::FEATURED_AT_END] as $pattern) {
            $name = preg_replace_callback($pattern, function (array $match) use (&$featured): string {
                $featured[] = $this->tidy($match[1]);

                return '';
            }, $name) ?? $name;
        }

        $name = $this->tidy($name);

        return $name === '' ? [$text, []] : [$name, $featured];
    }

    private function moveArticleToFront(string $name): string
    {
        return preg_replace('/^(.+),\s+(The)$/iu', '$2 $1', $name) ?? $name;
    }
}
