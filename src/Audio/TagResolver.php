<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Name\IsrcParser;

/**
 * Picks the best value for each field when a file has several kinds of tags.
 *
 * The kinds are tried in a fixed order, starting with a station's own cart data and ending with the
 * Broadcast Wave description, which can hold any text. The first usable value wins. Placeholders such as
 * "Unknown Artist" and settings that playout software stores in tags are skipped.
 *
 * Fields can have several names, so this also knows that a record label may be stored as "publisher".
 */
final readonly class TagResolver
{
    /** ID3v1 comes late because it cuts values off at 30 characters. */
    private const array SOURCES = ['cart', 'id3v2', 'vorbiscomment', 'quicktime', 'asf', 'ape', 'riff', 'id3v1', 'bext'];

    private const array PLACEHOLDERS = ['unknown artist', 'unknown album', 'unknown title'];

    /** PlayoutONE keeps its own settings in the album field. */
    private const string PLAYOUT_DATA = '/^PlayoutONE Meta Data,/i';

    private const string MUSICBRAINZ_ID = '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i';

    public function __construct(
        private AudioFile $file,
        private IsrcParser $isrcs = new IsrcParser(),
    ) {}

    /**
     * The main artist as tagged, which can still include featured artists.
     */
    public function artist(): ?string
    {
        return $this->first(['artist']);
    }

    /**
     * The title as tagged, which can still include version labels, or even the artist.
     */
    public function title(): ?string
    {
        return $this->first(['title']);
    }

    /**
     * The album. WAV files store it as "product".
     */
    public function album(): ?string
    {
        return $this->first(['album', 'product']);
    }

    /**
     * The genre. Radio files sometimes hold a category here instead.
     */
    public function genre(): ?string
    {
        return $this->first(['genre']);
    }

    /**
     * The record label.
     */
    public function label(): ?string
    {
        return $this->first(['label', 'organization', 'publisher']);
    }

    /**
     * The first valid recording code. Anything else in the field is skipped.
     */
    public function isrc(): ?string
    {
        foreach ($this->values(['isrc']) as $value) {
            $code = $this->isrcs->parse($value);

            if ($code !== null) {
                return $code;
            }
        }

        return null;
    }

    /**
     * The recording's ID at MusicBrainz.
     *
     * Most tags call this the track ID. The "release track ID" is something else, and is not used.
     */
    public function musicBrainzRecordingId(): ?string
    {
        return $this->musicBrainzId(['musicbrainz recording id', 'musicbrainz_trackid', 'musicbrainz track id']);
    }

    /**
     * The ID at MusicBrainz of the exact edition of the album.
     */
    public function musicBrainzReleaseId(): ?string
    {
        return $this->musicBrainzId(['musicbrainz_albumid', 'musicbrainz album id']);
    }

    /**
     * The first year found in any of the date fields, which use many different forms.
     */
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
     * Understands "3", "3/12" and "3-12", and a total in a field of its own.
     */
    public function trackPosition(): TrackPosition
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

        // Some software writes 0 when it does not know.
        return new TrackPosition(number: $number === 0 ? null : $number, total: $total === 0 ? null : $total);
    }

    /**
     * @param list<string> $names
     */
    private function musicBrainzId(array $names): ?string
    {
        $id = array_find($this->values($names), static fn(string $value): bool => preg_match(self::MUSICBRAINZ_ID, $value) === 1);

        return $id === null ? null : strtolower($id);
    }

    /**
     * @param list<string> $names
     */
    private function first(array $names): ?string
    {
        return array_first($this->values($names));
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
