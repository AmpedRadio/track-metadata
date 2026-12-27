<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Config;

use Mavrck\MusicianProfiler\Enums\FeaturedArtistPlacement;
use Mavrck\MusicianProfiler\Enums\VersionType;

/**
 * Every setting has a default, so pass only the ones you want to change.
 */
final readonly class ProfilerConfig
{
    /** Category names and aliases from AES46-2002 annex A, plus common variations. */
    public const array DEFAULT_NOT_SONG_CATEGORIES = [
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

    public const array DEFAULT_SONG_CATEGORIES = ['music', 'mus', 'musc', 'song', 'songs'];

    /**
     * @param list<VersionType> $hiddenVersions Version labels left out of the display title.
     * @param FeaturedArtistPlacement $featuredArtistPlacement Where featured artists are displayed.
     * @param list<string> $notSongCategories Categories that mark a file as not a song.
     * @param list<string> $songCategories Categories that mark a file as a song.
     * @param bool $includeEmbeddedArtwork Whether to return the image data stored in a file.
     */
    public function __construct(
        public array $hiddenVersions = [VersionType::Remaster],
        public FeaturedArtistPlacement $featuredArtistPlacement = FeaturedArtistPlacement::WithArtist,
        public array $notSongCategories = self::DEFAULT_NOT_SONG_CATEGORIES,
        public array $songCategories = self::DEFAULT_SONG_CATEGORIES,
        public bool $includeEmbeddedArtwork = false,
    ) {}
}
