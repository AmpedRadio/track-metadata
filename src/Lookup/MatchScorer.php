<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Lookup;

use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\TrackVersion;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use Normalizer;

/**
 * Decides how likely it is that a candidate is the track being looked for.
 *
 * The score runs from 0 to 1. It starts with how alike the artists and the titles are, and goes down when
 * something else disagrees:
 *
 * - A lot for a clearly different recording, such as a live version, another number in the title, or a
 *   duration that is far off.
 * - A little for another album, a radio edit or a slightly different duration.
 * - Not at all for a remaster.
 *
 * A matching ISRC gives a full score when both the artist and the title agree, because files can carry the code of
 * another song. A matching MusicBrainz ID needs one of them. Case, accents, punctuation and a leading "The" are
 * ignored when names are compared.
 */
final readonly class MatchScorer
{
    private const float SIMILAR = 0.8;

    /** In other alphabets, such marks make another letter: "ハハ" and "パパ" are different words. */
    private const string ACCENTS = '/(?<=[\p{Latin}\p{Greek}\p{Cyrillic}\p{Hebrew}\p{Arabic}])\p{Mn}+/u';

    private const float OTHER_NUMBER = 0.6;

    /** Rules out a short title with a word added, but not a long one. */
    private const float EXTRA_WORDS = 0.9;

    /** Comparing takes far longer for long names, and names are almost never this long. */
    private const int LONGEST_NAME = 200;

    public function __construct(
        private TrackNameParser $names = new TrackNameParser(),
    ) {}

    /**
     * Rates a candidate from 0 (nothing alike) to 1 (certain).
     */
    public function score(TrackQuery $query, TrackCandidate $candidate): float
    {
        $artist = $this->artistSimilarity($query, $candidate);
        $title = $this->names->title($candidate->title);
        $titleSimilarity = $this->titleSimilarity($query->title, $title->name);

        if ($this->isSameRecording($query, $candidate, $title->name, $artist >= self::SIMILAR, $titleSimilarity >= self::SIMILAR)) {
            return 1.0;
        }

        return $artist
            * $titleSimilarity
            * $this->versionFactor($query->versions, $this->versions($candidate))
            * $this->durationFactor($query->duration, $candidate->duration)
            * $this->albumFactor($query->album, $candidate->album);
    }

    /**
     * Whether a candidate is the same version, such as the live one. A remaster counts as the same.
     *
     * @param list<VersionType> $wanted
     */
    public function isSameVersion(array $wanted, TrackCandidate $candidate): bool
    {
        return $this->versionFactor($wanted, $this->versions($candidate)) === 1.0;
    }

    /**
     * Whether two names are most likely the same, apart from small differences in spelling.
     */
    public function areSimilar(string $first, string $second): bool
    {
        return $this->similarity($first, $second) >= self::SIMILAR;
    }

    /**
     * Whether two names are the same apart from case, accents and punctuation.
     */
    public function areSameName(string $first, string $second): bool
    {
        return $this->simplify($first) === $this->simplify($second);
    }

    /**
     * Whether a candidate is by the artist that was asked for, or credits them.
     */
    public function areSameArtist(TrackQuery $query, TrackCandidate $candidate): bool
    {
        return $this->artistSimilarity($query, $candidate) >= self::SIMILAR;
    }

    /**
     * Ignores edition names, so "Supernatural (Legacy Edition)" is the same album as "Supernatural".
     */
    public function isSameAlbum(string $first, string $second): bool
    {
        return $this->areSimilar($first, $second)
            || $this->areSimilar($this->withoutBrackets($first), $this->withoutBrackets($second));
    }

    /**
     * How well an album fits: 0 for another album, and up to 2 for exactly the same name.
     */
    public function albumFit(string $wanted, ?string $found): float
    {
        return $found !== null && $this->isSameAlbum($wanted, $found) ? 1.0 + $this->similarity($wanted, $found) : 0.0;
    }

    /**
     * Whether the codes say so, and the names do not contradict it.
     */
    private function isSameRecording(TrackQuery $query, TrackCandidate $candidate, string $title, bool $hasArtist, bool $hasTitle): bool
    {
        if (! $hasArtist && ! $hasTitle) {
            return false;
        }

        if ($query->musicBrainzRecordingId === $candidate->id) {
            return true;
        }

        return $query->isrc !== null && in_array($query->isrc, $candidate->isrcs, true)
            && ($hasArtist || $this->isPartOf($query->artist, $candidate->artist) || $this->isInOtherAlphabet($query->artist, $candidate->artist))
            && ($hasTitle || $this->isInOtherAlphabet($query->title, $title));
    }

    /**
     * Whether one artist is a shorter form of the other, such as "Kendrick" for "Kendrick Lamar".
     */
    private function isPartOf(string $first, string $second): bool
    {
        [$firstWords, $secondWords] = [explode(' ', $this->simplify($first)), explode(' ', $this->simplify($second))];

        return array_diff($firstWords, $secondWords) === [] || array_diff($secondWords, $firstWords) === [];
    }

    /**
     * Whether names cannot be compared, such as "Hikaru Utada" and "宇多田ヒカル".
     */
    private function isInOtherAlphabet(string $first, string $second): bool
    {
        $isLatin = static fn(string $text): bool => preg_match('/\p{Latin}/u', $text) === 1;
        $isOther = static fn(string $text): bool => preg_match('/\p{L}/u', $text) === 1 && ! $isLatin($text);

        return ($isLatin($first) && $isOther($second)) || ($isOther($first) && $isLatin($second));
    }

    private function withoutBrackets(string $text): string
    {
        $short = trim(preg_replace('/\s*[(\[][^)\]]*[)\]]/u', '', $text) ?? $text);

        return $short === '' ? $text : $short;
    }

    private function artistSimilarity(TrackQuery $query, TrackCandidate $candidate): float
    {
        $everyone = implode(' ', [$query->artist, ...$query->featuredArtists]);

        return max(
            $this->similarity($query->artist, $this->names->artist($candidate->artist)->name),
            $this->similarity($everyone, $candidate->artist),
            $this->isCreditedIn($query->artist, $candidate->artist) ? 1.0 : 0.0,
        );
    }

    /**
     * Whether an artist is one of the names in a longer credit, such as "Prince" in "Prince & The Revolution".
     *
     * This counts as a full match. Otherwise a rare copy credited to "Prince" alone would beat the well-known recording.
     */
    private function isCreditedIn(string $artist, string $credit): bool
    {
        // Similar is not enough here, or "Prince" would match "Princess & Friends".
        return in_array($this->simplify($artist), array_map($this->simplify(...), $this->names->creditedNames($credit)), true);
    }

    /**
     * @param list<VersionType> $wanted
     * @param list<VersionType> $found
     */
    private function versionFactor(array $wanted, array $found): float
    {
        $factor = 1.0;

        foreach (VersionType::cases() as $type) {
            if (in_array($type, $wanted, true) !== in_array($type, $found, true)) {
                $factor = min($factor, match ($type) {
                    VersionType::Remaster => 1.0,
                    VersionType::RadioEdit => 0.95,
                    VersionType::Extended => 0.9,
                    default => 0.6,
                });
            }
        }

        return $factor;
    }

    private function durationFactor(?float $wanted, ?float $found): float
    {
        if ($wanted === null || $found === null) {
            return 1.0;
        }

        $difference = abs($wanted - $found);

        return match (true) {
            $difference <= 5 => 1.0,
            $difference <= 15 => 0.97,
            $difference <= 45 => 0.9,
            default => 0.75,
        };
    }

    /**
     * @return list<VersionType>
     */
    private function versions(TrackCandidate $candidate): array
    {
        $versions = array_map(
            static fn(TrackVersion $version): VersionType => $version->type,
            $this->names->title($candidate->title)->versions,
        );
        $noted = VersionType::fromLabel($candidate->note ?? '');

        return $noted === null ? $versions : [...$versions, $noted];
    }

    /**
     * Stricter than for other names, because "Pt. 1" and "Pt. 2" or "I Want You" and "I Want You Back" are different songs.
     */
    private function titleSimilarity(string $first, string $second): float
    {
        $similarity = $this->similarity($first, $second);
        [$first, $second] = [$this->simplify($first), $this->simplify($second)];
        $firstDigits = preg_replace('/\D+/', '', $first) ?? '';
        $secondDigits = preg_replace('/\D+/', '', $second) ?? '';

        if ($firstDigits !== '' && $secondDigits !== '' && $firstDigits !== $secondDigits) {
            return $similarity * self::OTHER_NUMBER;
        }

        [$firstWords, $secondWords] = [explode(' ', $first), explode(' ', $second)];
        $hasExtraWords = count($firstWords) !== count($secondWords)
            && (array_diff($firstWords, $secondWords) === [] || array_diff($secondWords, $firstWords) === []);

        return $hasExtraWords ? $similarity * self::EXTRA_WORDS : $similarity;
    }

    private function albumFactor(?string $wanted, ?string $found): float
    {
        return $wanted === null || $found === null || $this->isSameAlbum($wanted, $found) ? 1.0 : 0.97;
    }

    private function similarity(string $first, string $second): float
    {
        $first = $this->simplify($first);
        $second = $this->simplify($second);

        if ($first === '' || $second === '') {
            return 0.0;
        }

        [$first, $second] = $this->asSingleBytes($first, $second);
        similar_text($first, $second, $percent);

        return $percent / 100;
    }

    /**
     * Swaps every character for one byte of its own. PHP compares bytes, so without this two different
     * Japanese or Cyrillic titles look alike, because their characters start with the same bytes.
     *
     * @return array{string, string}
     */
    private function asSingleBytes(string $first, string $second): array
    {
        $characters = array_values(array_unique([...mb_str_split($first), ...mb_str_split($second)]));

        // One byte has room for 256 different characters, far more than any real title uses.
        if (count($characters) > 256) {
            return [$first, $second];
        }

        $bytes = [];

        foreach ($characters as $index => $character) {
            $bytes[$character] = chr($index % 256);
        }

        return [strtr($first, $bytes), strtr($second, $bytes)];
    }

    /**
     * Ignores case, accents, punctuation and a leading "The". Text made only of symbols is kept.
     */
    private function simplify(string $text): string
    {
        $text = mb_substr($text, 0, self::LONGEST_NAME);
        $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
        $text = mb_strtolower(is_string($decomposed) ? $decomposed : $text);
        $text = str_replace('&', ' and ', $text);
        $plain = preg_replace([self::ACCENTS, '/[\'’`.]/u', '/[^\p{L}\p{M}\p{N}]+/u', '/^ ?the /u'], ['', '', ' ', ''], $text) ?? $text;
        $plain = trim($plain);

        return $plain === '' ? trim($text) : $plain;
    }
}
