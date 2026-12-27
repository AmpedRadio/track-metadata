<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Analysis;

use Mavrck\MusicianProfiler\Data\AudioFile;

/**
 * Picks the best value for each field when a file has several kinds of tags.
 */
final readonly class TagResolver
{
    /** ID3v1 comes late because it cuts values off at 30 characters. */
    private const array SOURCES = ['cart', 'id3v2', 'vorbiscomment', 'quicktime', 'ape', 'riff', 'id3v1', 'bext'];

    private const array PLACEHOLDERS = ['unknown artist', 'unknown album', 'unknown title'];

    /** PlayoutONE keeps its own settings in the album field. */
    private const string PLAYOUT_DATA = '/^PlayoutONE Meta Data,/i';

    public function __construct(
        private AudioFile $file,
    ) {}

    public function artist(): ?string
    {
        return $this->first(['artist']);
    }

    public function title(): ?string
    {
        return $this->first(['title']);
    }

    public function album(): ?string
    {
        return $this->first(['album', 'product']);
    }

    public function genre(): ?string
    {
        return $this->first(['genre']);
    }

    public function label(): ?string
    {
        return $this->first(['label', 'organization', 'publisher']);
    }

    public function isrc(): ?string
    {
        foreach ($this->values(['isrc']) as $value) {
            $code = preg_replace('/^ISRC|[\s-]/', '', strtoupper($value)) ?? '';

            if (preg_match('/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/', $code) === 1) {
                return $code;
            }
        }

        return null;
    }

    public function year(): ?int
    {
        foreach ($this->values(['year', 'date', 'recording_time', 'creation_date', 'creationdate', 'original_year']) as $value) {
            if (preg_match('/\b(1[89]\d{2}|20\d{2})(?!\d)/', $value, $match) === 1) {
                return (int) $match[1];
            }
        }

        return null;
    }

    /**
     * @return array{int|null, int|null} The track number and the number of tracks.
     */
    public function trackPosition(): array
    {
        $number = null;
        $total = null;

        foreach ($this->values(['track_number', 'tracknumber', 'track', 'part']) as $value) {
            if (preg_match('/^(\d{1,4})(?:\s*[\/-]\s*(\d{1,4}))?$/', $value, $match) === 1) {
                $number = (int) $match[1];
                $total = isset($match[2]) ? (int) $match[2] : null;

                break;
            }
        }

        if ($total === null) {
            $value = $this->first(['totaltracks', 'tracktotal']);
            $total = $value !== null && ctype_digit($value) ? (int) $value : null;
        }

        return [$number ?: null, $total ?: null];
    }

    /**
     * @param list<string> $names
     */
    private function first(array $names): ?string
    {
        return $this->values($names)[0] ?? null;
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function values(array $names): array
    {
        $values = [];

        foreach (self::SOURCES as $source) {
            foreach ($names as $name) {
                foreach ($this->file->tags[$source][$name] ?? [] as $value) {
                    if ($this->isUsable($source, $name, $value)) {
                        $values[] = $value;
                    }
                }
            }
        }

        return $values;
    }

    private function isUsable(string $source, string $name, string $value): bool
    {
        // getID3 repeats the bext description as a riff title.
        $isBextCopy = $source === 'riff' && in_array($value, $this->file->tags['bext'][$name] ?? [], true);

        return ! $isBextCopy
            && ! in_array(mb_strtolower($value), self::PLACEHOLDERS, true)
            && preg_match(self::PLAYOUT_DATA, $value) !== 1;
    }
}
