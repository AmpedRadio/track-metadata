<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata;

use AmpedRadio\TrackMetadata\Audio\AudioFileReaderInterface;
use AmpedRadio\TrackMetadata\Audio\GetId3AudioFileReader;
use AmpedRadio\TrackMetadata\Audio\TagResolver;
use AmpedRadio\TrackMetadata\Config\CountryCode;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentClassifier;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Download\FileDownloaderInterface;
use AmpedRadio\TrackMetadata\Download\HttpFileDownloader;
use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\DownloadFailedException;
use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UnsupportedFormatException;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Lookup\LookupResult;
use AmpedRadio\TrackMetadata\Lookup\TrackLookup;
use AmpedRadio\TrackMetadata\Name\ArtistTitle;
use AmpedRadio\TrackMetadata\Name\FilenameParser;
use AmpedRadio\TrackMetadata\Name\IsrcParser;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Recognition\AuddRecognizer;
use AmpedRadio\TrackMetadata\Recognition\CachedRecognizer;
use AmpedRadio\TrackMetadata\Recognition\RecognitionResult;
use AmpedRadio\TrackMetadata\Recognition\RecognizerInterface;
use AmpedRadio\TrackMetadata\Recognition\TrackRecognition;
use AmpedRadio\TrackMetadata\Source\ArtistImageSourceInterface;
use AmpedRadio\TrackMetadata\Source\ArtworkSourceInterface;
use AmpedRadio\TrackMetadata\Source\CachedArtistImageSource;
use AmpedRadio\TrackMetadata\Source\CachedArtworkSource;
use AmpedRadio\TrackMetadata\Source\CachedSource;
use AmpedRadio\TrackMetadata\Source\CoverArtArchiveSource;
use AmpedRadio\TrackMetadata\Source\ItunesSource;
use AmpedRadio\TrackMetadata\Source\MusicBrainzSource;
use AmpedRadio\TrackMetadata\Source\SourceCache;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\SourceType;
use AmpedRadio\TrackMetadata\Source\TheAudioDbSource;
use GuzzleHttp\Client;
use Psr\Http\Client\ClientInterface;
use Psr\SimpleCache\CacheInterface;

/**
 * Turns audio files, URLs and text into track profiles, and looks those up online.
 *
 * This is the class to start with. It works in two steps, so that a song can be shown straight away
 * and improved later:
 *
 * 1. A `from...()` method reads what is already known and cleans it up. Only `fromUrl()` uses the network.
 * 2. `lookUp()` asks the online sources for better names, links, artwork and missing details.
 *
 *     $profiler = new TrackProfiler();
 *     $track = $profiler->fromString('Santana - Smooth (feat. Rob Thomas)');
 *     $result = $profiler->lookUp($track);
 *
 * When a file's names are missing or doubtful, `recognize()` can identify it by its sound. That needs a paid
 * service, so it only happens when you ask for it.
 *
 * Everything has a default. Pass a ProfilerConfig to change settings, or your own HTTP client, cache,
 * file reader or downloader to replace a part. Reuse one instance for several songs, because it keeps
 * track of how often each service was called.
 */
final readonly class TrackProfiler
{
    private TrackNameParser $names;

    private FilenameParser $filenames;

    private IsrcParser $isrcs;

    private ContentClassifier $classifier;

    private TrackProfileFactory $profiles;

    private TrackLookup $lookup;

    private FileDownloaderInterface $downloader;

    private ?TrackRecognition $recognition;

    public function __construct(
        private ProfilerConfig $config = new ProfilerConfig(),
        private AudioFileReaderInterface $reader = new GetId3AudioFileReader(),
        ?ClientInterface $httpClient = null,
        ?CacheInterface $cache = null,
        ?FileDownloaderInterface $downloader = null,
    ) {
        $this->names = new TrackNameParser();
        $this->filenames = new FilenameParser($this->names);
        $this->isrcs = new IsrcParser();
        $this->classifier = new ContentClassifier($config);
        $this->downloader = $downloader ?? new HttpFileDownloader(
            policy: new UrlPolicy($config->allowedHosts),
            maxSize: $config->maxFileSize,
            maxTime: $config->maxDownloadTime,
            userAgent: $config->userAgent,
        );
        $this->profiles = new TrackProfileFactory($config, $this->names);
        $client = new JsonClient(
            client: $httpClient ?? new Client(['timeout' => 10, 'connect_timeout' => 5]),
            userAgent: $config->userAgent,
            maxWait: $config->maxWait,
        );
        $sourceCache = $cache === null ? null : new SourceCache($cache, ttl: $config->cacheTtl);
        $recognizer = $this->recognizer($client, $sourceCache);
        $this->recognition = $recognizer === null ? null : new TrackRecognition($recognizer, $this->profiles, $config->minimumConfidence);
        $this->lookup = new TrackLookup(
            config: $config,
            sources: $this->sources($client, $sourceCache),
            profiles: $this->profiles,
        );
    }

    /**
     * @param string|null $originalFilename The real name of an upload or download saved under a temporary one.
     *
     * @throws UnreadableFileException
     * @throws UnsupportedFormatException
     */
    public function fromFile(string $path, ?string $originalFilename = null): TrackProfile
    {
        $file = $this->reader->read($path, withArtwork: $this->config->includeEmbeddedArtwork);
        $tags = new TagResolver($file);
        $names = $this->fillGaps($tags->artist(), $tags->title(), $originalFilename ?? $path);
        $position = $tags->trackPosition();
        $classification = $this->classifier->classify($file);

        if ($classification->type === ContentType::Unknown) {
            $classification = $this->classifier->classifyText(
                $this->names->tidy($names->artist ?? ''),
                $this->names->tidy($names->title ?? ''),
            );
        }

        return $this->profiles->create(
            artist: $names->artist,
            title: $names->title,
            album: $tags->album(),
            isrc: $tags->isrc(),
            genre: $tags->genre(),
            label: $tags->label(),
            year: $tags->year(),
            duration: $file->duration,
            trackNumber: $position->number,
            trackTotal: $position->total,
            classification: $classification,
            file: $file,
            musicBrainzRecordingId: $tags->musicBrainzRecordingId(),
            musicBrainzReleaseId: $tags->musicBrainzReleaseId(),
        );
    }

    /**
     * Downloads a file to a temporary place, reads it and deletes it again.
     *
     * Only hosts listed in the config's allowedHosts can be used, and none are by default.
     *
     * @param string|null $originalFilename The file's real name, when the URL does not end with it.
     *
     * @throws UrlNotAllowedException
     * @throws DownloadFailedException
     * @throws UnreadableFileException
     * @throws UnsupportedFormatException
     */
    public function fromUrl(string $url, ?string $originalFilename = null): TrackProfile
    {
        $path = tempnam(sys_get_temp_dir(), 'profiler-');

        if ($path === false) {
            throw new DownloadFailedException('A temporary file could not be created.');
        }

        try {
            $this->downloader->download($url, $path);

            return $this->fromFile($path, $originalFilename ?? rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))));
        } finally {
            unlink($path);
        }
    }

    /**
     * Pass whatever else is known. The duration and ISRC help to find the right recording.
     *
     * @param float|null $duration In seconds.
     * @param string|null $isrc Left out when it is not a valid code.
     *
     * @throws InvalidArgumentException when the artist or title is empty
     */
    public function fromText(
        string $artist,
        string $title,
        ?string $album = null,
        ?float $duration = null,
        ?int $year = null,
        ?string $label = null,
        ?string $isrc = null,
    ): TrackProfile {
        if ($this->names->tidy($artist) === '' || $this->names->tidy($title) === '') {
            throw new InvalidArgumentException('Both an artist and a title are required.');
        }

        return $this->profiles->create(
            artist: $artist,
            title: $title,
            album: $album,
            isrc: $isrc === null ? null : $this->isrcs->parse($isrc),
            label: $label,
            year: $year,
            duration: $duration > 0.0 ? $duration : null,
            classification: $this->classifier->classifyText($this->names->tidy($artist), $this->names->tidy($title)),
        );
    }

    /**
     * Accepts "Artist - Title", the form most streams use for what is playing now.
     *
     * @throws InvalidArgumentException when the text is empty
     */
    public function fromString(string $text): TrackProfile
    {
        if ($this->names->tidy($text) === '') {
            throw new InvalidArgumentException('The text is empty.');
        }

        $names = $this->names->split($text);

        return $this->profiles->create(
            artist: $names->artist,
            title: $names->title,
            classification: $this->classifier->classifyText($names->artist, $names->title),
        );
    }

    /**
     * Looks a track up online, to improve its names and find links and artwork.
     *
     * A source that is unavailable is reported in the result, not thrown.
     *
     * @param string|null $country Two-letter code of the store to search, instead of the configured one.
     * @param bool $evenIfNotSong Look up jingles, ads and the like too.
     *
     * @throws InvalidArgumentException when the country is not a two-letter code
     */
    public function lookUp(TrackProfile $track, ?string $country = null, bool $evenIfNotSong = false): LookupResult
    {
        return $this->lookup->find($track, $country, $evenIfNotSong);
    }

    /**
     * Identifies a file by its sound, to fill in missing names or to check the ones it has.
     *
     * Every call can cost money and sends part of the sound to another company, so use it for files that need it.
     * Set `auddToken` first. Names are never replaced when the sound disagrees with them. A service that is
     * unavailable is reported in the result, not thrown.
     *
     * @param string $path A local file.
     * @param TrackProfile|null $track The file's profile, when you already have it.
     * @param string|null $country Two-letter code of the store to link to, instead of the configured one.
     * @param bool $evenIfNotSong Recognize jingles, ads and the like too.
     *
     * @throws InvalidArgumentException when no service is set, or the country is not a two-letter code
     * @throws UnreadableFileException
     * @throws UnsupportedFormatException
     */
    public function recognize(string $path, ?TrackProfile $track = null, ?string $country = null, bool $evenIfNotSong = false): RecognitionResult
    {
        if ($this->recognition === null) {
            throw new InvalidArgumentException('Set auddToken or recognizer in the config to recognize songs.');
        }

        $country = $country === null ? $this->config->country : new CountryCode($country)->value;
        $track ??= $this->fromFile($path);
        // Also makes sure that the path is a local audio file, before any of it is sent.
        $file = $this->reader->read($path);

        return $this->recognition->recognize($path, $file, $track, $country, $evenIfNotSong);
    }

    private function recognizer(JsonClient $client, ?SourceCache $cache): ?RecognizerInterface
    {
        $token = $this->config->auddToken ?? '';
        $recognizer = $this->config->recognizer ?? ($token === '' ? null : new AuddRecognizer($client, $token));

        return $recognizer === null || $cache === null ? $recognizer : new CachedRecognizer($recognizer, $cache);
    }

    private function fillGaps(?string $artist, ?string $title, string $filename): ArtistTitle
    {
        if ($artist !== null && $title !== null) {
            return new ArtistTitle(artist: $artist, title: $title);
        }

        if ($title !== null) {
            $parts = $this->names->split($title);

            // In "Smooth - Live", the second part is not a title.
            if ($parts->artist !== null && VersionType::fromLabel($parts->title ?? '') === null) {
                return $parts;
            }
        }

        $guess = $this->filenames->parse($filename);

        if ($title === null) {
            return new ArtistTitle(artist: $artist ?? $guess->artist, title: $guess->title);
        }

        // Only trust the filename's artist when it is clearly about the same track.
        $isSameTitle = mb_strtolower($title) === mb_strtolower($guess->title ?? '');

        return new ArtistTitle(artist: $isSameTitle ? $guess->artist : null, title: $title);
    }

    /**
     * @return list<SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface>
     */
    private function sources(JsonClient $client, ?SourceCache $sourceCache): array
    {
        $sources = array_map(static fn(SourceType|SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface $source) => match ($source) {
            SourceType::Itunes => new ItunesSource($client),
            SourceType::MusicBrainz => new MusicBrainzSource($client),
            SourceType::CoverArtArchive => new CoverArtArchiveSource($client),
            default => $source,
        }, $this->config->sources);

        if ($this->config->theAudioDbKey !== null && $this->config->theAudioDbKey !== '') {
            $sources[] = new TheAudioDbSource($client, $this->config->theAudioDbKey);
        }

        if ($sourceCache === null) {
            return $sources;
        }

        $cached = [];

        // One class can do several of these jobs, and each is remembered separately.
        foreach ($sources as $source) {
            if ($source instanceof SourceInterface) {
                $cached[] = new CachedSource($source, $sourceCache);
            }

            if ($source instanceof ArtworkSourceInterface) {
                $cached[] = new CachedArtworkSource($source, $sourceCache);
            }

            if ($source instanceof ArtistImageSourceInterface) {
                $cached[] = new CachedArtistImageSource($source, $sourceCache);
            }
        }

        return $cached;
    }
}
