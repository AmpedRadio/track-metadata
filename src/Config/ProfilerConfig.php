<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Config;

use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Recognition\RecognizerInterface;
use AmpedRadio\TrackMetadata\Source\ArtistImageSourceInterface;
use AmpedRadio\TrackMetadata\Source\ArtworkSourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceType;
use SensitiveParameter;

/**
 * All settings in one place.
 *
 * Every setting has a default, so pass only the ones you want to change, by name:
 *
 *     new ProfilerConfig(country: 'CA', includeLabel: true);
 *
 * Settings that make no sense, such as a confidence above 1, are refused right away. The default lists are
 * public constants, so that you can add to them instead of copying them.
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

    /** Two-letter code of the store to search. */
    public string $country;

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
     * @param string|null $auddToken Your token for AudD. Lets `recognize()` identify songs by their sound.
     * @param RecognizerInterface|null $recognizer Your own way to identify songs by their sound, instead of AudD.
     * @param string $userAgent Name your app and a way to reach you. MusicBrainz asks for this.
     *
     * @throws InvalidArgumentException when a setting makes no sense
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
        string $country = 'US',
        public float $minimumConfidence = 0.8,
        public float $maxWait = 10.0,
        public int $cacheTtl = 604_800,
        public array $allowedHosts = [],
        public int $maxFileSize = 200_000_000,
        public float $maxDownloadTime = 60.0,
        #[SensitiveParameter]
        public ?string $theAudioDbKey = null,
        #[SensitiveParameter]
        public ?string $auddToken = null,
        public ?RecognizerInterface $recognizer = null,
        public string $userAgent = 'track-metadata',
    ) {
        $problem = match (true) {
            $minimumConfidence < 0.0 || $minimumConfidence > 1.0 => 'minimumConfidence must be from 0 to 1',
            $maxWait < 0.0 => 'maxWait may not be negative',
            $cacheTtl < 1 => 'cacheTtl must be at least 1 second',
            $maxFileSize < 1 => 'maxFileSize must be at least 1 byte',
            $maxDownloadTime <= 0.0 => 'maxDownloadTime must be more than 0 seconds',
            default => null,
        };

        if ($problem !== null) {
            throw new InvalidArgumentException("{$problem}.");
        }

        $this->country = new CountryCode($country)->value;
    }
}
