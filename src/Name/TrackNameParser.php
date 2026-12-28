<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * Splits artist and title text into the name itself and the extras around it.
 *
 * It understands the common ways of writing these, including the short forms radio stations use:
 *
 * - Featured artists: "feat. Name", "(ft. Name)", "f/Name" and "(w/Name)".
 * - Versions: "(Live)", "[Radio Edit]" and "- 2011 Remaster". VersionType lists the kinds.
 * - Extras that are left out: "(from the film ...)" and a two-digit year, such as "(88)".
 *
 * Brackets with any other text are kept, because they are often part of the title. Main artists joined by
 * "&" or "and" are not split, because that is often one act, such as "Simon & Garfunkel".
 *
 * Text over 1000 characters is not a name, and is only tidied. Splitting it could take minutes.
 */
final readonly class TrackNameParser
{
    private const string FEATURED_IN_BRACKETS = '/\s*[(\[]\s*(?:(?:feat\.?|ft\.?|featuring)\s+|[fw]\/\s*)([^)\]]+)[)\]]/iu';

    /** "ft" needs its dot here, so that "Six Ft Under" is left alone. */
    private const string FEATURED_AT_END = '/\s+(?:(?:feat\.?|ft\.|featuring)\s+|[fw]\/\s*)([^(\[]+?)(?=\s*[(\[]|\s+[-\x{2013}\x{2014}]\s|$)/iu';

    private const string BRACKETED = '/\s*[(\[]([^()\[\]]+)[)\]]/u';

    /** Such as "(from the Netflix Film ...)" or "[From "Frozen"]". */
    private const string FROM_A_FILM = '/\s*[(\[]\s*(?:music )?from (?:["“\'‘]|[^()\[\]]*\b(?:film|movie|motion picture|soundtrack|series|musical|netflix)\b)[^()\[\]]*[)\]]/iu';

    /** How some stations add a song's year, such as "(88)". */
    private const string SHORT_YEAR = '/(?<=\S)\s*\(\d{2}\)$/u';

    private const string DASH_SUFFIX = '/^(.+)\s+[-\x{2013}\x{2014}]\s+(.+?)$/u';

    /** Labels end like this, or say where it was recorded. "Acoustic Soul" is a title. */
    private const string ONLY_A_LABEL = '/\b(?:live|acoustic|instrumental|karaoke|demo|extended|version|edit|mix|remix(?:ed)?|re-?master(?:ed)?|session|recording|\d{4})$|^(?:recorded )?live (?:at|from|in|on)\b/iu';

    private const int LONGEST_NAME = 1000;

    public function __construct(
        private TextDecoder $decoder = new TextDecoder(),
    ) {}

    /**
     * Separates featured artists, and turns "Beatles, The" into "The Beatles".
     */
    public function artist(string $text): ParsedName
    {
        $original = $this->tidy($text);

        if (mb_strlen($original) > self::LONGEST_NAME) {
            return new ParsedName($original);
        }

        [$name, $featured] = $this->takeFeaturedArtists($original);

        return new ParsedName($this->moveArticleToFront($name), $featured);
    }

    /**
     * Separates featured artists and version labels, and leaves out film notes and short years.
     */
    public function title(string $text): ParsedName
    {
        $original = $this->tidy($text);

        if (mb_strlen($original) > self::LONGEST_NAME) {
            return new ParsedName($original);
        }

        [$name, $featured] = $this->takeFeaturedArtists($original);
        $name = preg_replace(self::FROM_A_FILM, '', $name) ?? $name;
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

        $stripped = $this->tidy(preg_replace(self::SHORT_YEAR, '', $stripped) ?? $stripped);

        // A title that is nothing but a label, such as "(Live)", is the title.
        return $stripped === ''
            ? new ParsedName($original)
            : new ParsedName(name: $stripped, featuredArtists: $featured, versions: $versions);
    }

    /**
     * The separate names in a credit, such as "Prince" and "The Revolution" in "Prince & The Revolution".
     *
     * @return list<string>
     */
    public function creditedNames(string $credit): array
    {
        $names = preg_split('/\s*[,;]\s*(?:(?:&|and)\s+)?|\s+(?:&|\+|and|with)\s+/iu', $credit);

        return $names === false ? [$credit] : $names;
    }

    /**
     * Splits "Artist - Title" at the first dash.
     */
    public function split(string $text): ArtistTitle
    {
        $text = $this->tidy($text);

        return preg_match('/^(.+?)\s+[-\x{2013}\x{2014}]\s+(.+)$/u', $text, $match) === 1
            ? new ArtistTitle(artist: $match[1], title: $match[2])
            : new ArtistTitle(artist: null, title: $text);
    }

    /**
     * Splits a title that may have the artist in front of it.
     *
     * Unlike `split()`, this knows that "Smooth - Live" is only a title.
     */
    public function splitTitle(string $text): ArtistTitle
    {
        $parts = $this->split($text);
        // In "Smooth - Remix", this is still the label. In "Santana - Smooth - Remix", it is the title.
        $name = $this->title($parts->title ?? '')->name;
        $isLabel = VersionType::fromLabel($name) !== null && preg_match(self::ONLY_A_LABEL, $name) === 1;

        return $isLabel ? new ArtistTitle(artist: null, title: $this->tidy($text)) : $parts;
    }

    /**
     * Fixes the encoding, and removes extra spaces and invisible null characters.
     */
    public function tidy(string $text): string
    {
        $text = $this->decoder->decode($text);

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
