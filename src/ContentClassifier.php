<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use Mavrck\MusicianProfiler\File\AudioFile;

/**
 * Tells songs from ads, jingles and the like, using only what is in the file.
 */
final readonly class ContentClassifier
{
    /** Category names and aliases from AES46-2002 annex A, plus common variations. */
    public const array NOT_SONG_VALUES = [
        'ad', 'ads', 'advert', 'adverts', 'advertisement', 'advertisements',
        'announcer stack', 'stk', 'stak',
        'bed', 'beds',
        'commercial', 'commercials', 'com', 'comm',
        'contest', 'contests', 'con', 'cont',
        'daily play lists', 'day',
        'emergency broadcast', 'eb',
        'filler', 'fillers', 'fil', 'fill',
        'intros', 'int', 'intr',
        'jingle', 'jingles', 'jin', 'jing',
        'liner', 'liners', 'lin', 'line',
        'logo', 'logos', 'log',
        'magic call', 'mag', 'magi',
        'network delay', 'net', 'netw',
        'news', 'new',
        'promo', 'promos', 'pro', 'prom',
        'psa', 'public service announcement', 'public service announcements',
        'segue', 'segues', 'seg',
        'show', 'shows', 'shw',
        'sound bits', 'bit', 'bits',
        'sound effect', 'sound effects', 'efx', 'snd',
        'sports', 'spr', 'sprt',
        'spot', 'spots', 'spo',
        'stager', 'stagers', 'stg', 'stag',
        'station id', 'station ids', 'id',
        'sweep', 'sweeps', 'sweeper', 'sweepers', 'swp', 'swep',
        'test tone', 'test tones', 'tst', 'test',
    ];

    public const array SONG_VALUES = ['music', 'mus', 'musc', 'song', 'songs'];

    /** Where stations and tag editors put a category: tag type, then tag names. */
    private const array CATEGORY_TAGS = [
        'cart' => ['category', 'classification'],
        'id3v2' => ['genre', 'content_group_description', 'grouping'],
        'id3v1' => ['genre'],
        'ape' => ['genre', 'grouping'],
        'vorbiscomment' => ['genre', 'grouping'],
        'quicktime' => ['genre', 'grouping'],
        'riff' => ['genre'],
    ];

    /**
     * @param list<string> $notSongValues
     * @param list<string> $songValues
     */
    public function __construct(
        private array $notSongValues = self::NOT_SONG_VALUES,
        private array $songValues = self::SONG_VALUES,
    ) {}

    public function classify(AudioFile $file): Classification
    {
        return $this->firstMatch($file, $this->notSongValues, ContentType::NotSong)
            ?? $this->firstMatch($file, $this->songValues, ContentType::Song)
            ?? new Classification(ContentType::Unknown);
    }

    /**
     * @param list<string> $wanted
     */
    private function firstMatch(AudioFile $file, array $wanted, ContentType $type): ?Classification
    {
        $wanted = array_map(mb_strtolower(...), $wanted);

        foreach (self::CATEGORY_TAGS as $source => $names) {
            foreach ($names as $name) {
                foreach ($file->tags[$source][$name] ?? [] as $value) {
                    if (in_array(mb_strtolower($value), $wanted, true)) {
                        return new Classification($type, "{$source} {$name}: {$value}");
                    }
                }
            }
        }

        return null;
    }
}
