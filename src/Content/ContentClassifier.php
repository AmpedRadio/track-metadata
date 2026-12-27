<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Content;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;

/**
 * Tells songs from ads, jingles and the like, without going online.
 *
 * This keeps a station's own audio from being looked up, and matched to a song that happens to have a
 * similar name. Files are judged by their category and genre tags. Text has no category, so it is only
 * searched for phrases such as "station ID".
 *
 * Categories must match as a whole, so "New" does not block the genre "New Wave". When a file has both kinds
 * of category, it counts as not a song. All the lists can be changed in ProfilerConfig.
 */
final readonly class ContentClassifier
{
    /** Where stations and tag editors put a category: tag type, then tag names. */
    private const array CATEGORY_TAGS = [
        'cart' => ['category', 'classification'],
        'id3v2' => ['genre', 'content_group_description', 'grouping'],
        'id3v1' => ['genre'],
        'ape' => ['genre', 'grouping'],
        'vorbiscomment' => ['genre', 'grouping'],
        'quicktime' => ['genre', 'grouping'],
        'asf' => ['genre', 'category', 'contentgroupdescription'],
        'riff' => ['genre'],
    ];

    public function __construct(
        private ProfilerConfig $config,
    ) {}

    /**
     * Judges a file by its category and genre tags.
     */
    public function classify(AudioFile $file): ContentClassification
    {
        return $this->firstMatch($file, $this->config->notSongCategories, ContentType::NotSong)
            ?? $this->firstMatch($file, $this->config->songCategories, ContentType::Song)
            ?? new ContentClassification(ContentType::Unknown);
    }

    /**
     * For text without a category. Looks for phrases that no song title is likely to have.
     */
    public function classifyText(?string ...$texts): ContentClassification
    {
        foreach ($this->config->notSongPhrases as $phrase) {
            foreach (array_filter($texts, is_string(...)) as $text) {
                if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/iu', $text) === 1) {
                    return new ContentClassification(ContentType::NotSong, "text: {$phrase}");
                }
            }
        }

        return new ContentClassification(ContentType::Unknown);
    }

    /**
     * @param list<string> $wanted
     */
    private function firstMatch(AudioFile $file, array $wanted, ContentType $type): ?ContentClassification
    {
        $wanted = array_map(mb_strtolower(...), $wanted);

        foreach (self::CATEGORY_TAGS as $source => $names) {
            foreach ($names as $name) {
                foreach ($file->tags[$source][$name] ?? [] as $value) {
                    if (in_array(mb_strtolower($value), $wanted, true)) {
                        return new ContentClassification($type, "{$source} {$name}: {$value}");
                    }
                }
            }
        }

        return null;
    }
}
