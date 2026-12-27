<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Config;

use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\ArtistImageSourceInterface;
use AmpedRadio\TrackMetadata\Source\ArtworkSourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceType;
use SensitiveParameter;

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

    public const array DEFAULT_NOT_SONG_PHRASES = [
        'station id', 'station ids', 'station ident', 'station identification', 'legal id', 'public service announcement',
    ];

    public const array DEFAULT_SONG_CATEGORIES = ['music', 'mus', 'musc', 'song', 'songs'];

    /**
     * @param list<VersionType> $hiddenVersions Version labels left out of the display title.
     * @param FeaturedArtistPlacement $featuredArtistPlacement Where featured artists are displayed.
     * @param list<string> $notSongCategories Categories that mark a file as not a song.
     * @param list<string> $notSongPhrases Words in an artist or title that mark it as not a song.
     * @param list<string> $songCategories Categories that mark a file as a song.
     * @param bool $includeEmbeddedArtwork Whether to return the image data stored in a file.
     * @param list<SourceType|SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface> $sources Where to look tracks up, in order of preference.
     * @param bool $includeLabel Whether to look up the record label. This takes one more MusicBrainz request per song.
     * @param string $country Two-letter code of the store to search.
     * @param float $minimumConfidence How sure a match must be, from 0 to 1, before it is used.
     * @param float $maxWait The most seconds to wait for a busy source, per request.
     * @param int $cacheTtl How many seconds to remember answers, when a cache is used. Empty answers last a day at most.
     * @param list<string> $allowedHosts Hosts that files may be fetched from, such as "cdn.example.com", "*.example.com" or "localhost:8000".
     * @param int $maxFileSize The largest file to download, in bytes.
     * @param float $maxDownloadTime The most seconds a download may take.
     * @param string|null $theAudioDbKey Your key for TheAudioDB. Adds pictures of artists when set.
     * @param string $userAgent Name your app and a way to reach you. MusicBrainz asks for this.
     */
    public function __construct(
        public array $hiddenVersions = [VersionType::Remaster],
        public FeaturedArtistPlacement $featuredArtistPlacement = FeaturedArtistPlacement::WithArtist,
        public array $notSongCategories = self::DEFAULT_NOT_SONG_CATEGORIES,
        public array $notSongPhrases = self::DEFAULT_NOT_SONG_PHRASES,
        public array $songCategories = self::DEFAULT_SONG_CATEGORIES,
        public bool $includeEmbeddedArtwork = false,
        public array $sources = [SourceType::Itunes, SourceType::MusicBrainz, SourceType::CoverArtArchive],
        public bool $includeLabel = false,
        public string $country = 'US',
        public float $minimumConfidence = 0.8,
        public float $maxWait = 10.0,
        public int $cacheTtl = 604_800,
        public array $allowedHosts = [],
        public int $maxFileSize = 200_000_000,
        public float $maxDownloadTime = 60.0,
        #[SensitiveParameter]
        public ?string $theAudioDbKey = null,
        public string $userAgent = 'track-metadata',
    ) {}
}
