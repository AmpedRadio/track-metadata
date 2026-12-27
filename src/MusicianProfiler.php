<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use InvalidArgumentException;
use Mavrck\MusicianProfiler\Source\SourceType;
use Mavrck\MusicianProfiler\Source\SourceInterface;
use Mavrck\MusicianProfiler\Source\MusicBrainzSource;
use Mavrck\MusicianProfiler\Source\ItunesSource;
use Mavrck\MusicianProfiler\Lookup\TrackLookup;
use Mavrck\MusicianProfiler\Lookup\LookupResult;
use Mavrck\MusicianProfiler\Http\JsonClient;
use Psr\Http\Client\ClientInterface;
use Psr\SimpleCache\CacheInterface;
use Mavrck\MusicianProfiler\Source\ArtistImageSourceInterface;
use Mavrck\MusicianProfiler\Source\ArtworkSourceInterface;
use Mavrck\MusicianProfiler\Source\CachedArtistImageSource;
use Mavrck\MusicianProfiler\Source\TheAudioDbSource;
use Mavrck\MusicianProfiler\Source\CachedArtworkSource;
use Mavrck\MusicianProfiler\Source\CachedSource;
use Mavrck\MusicianProfiler\Source\CoverArtArchiveSource;
use GuzzleHttp\Client;
use Mavrck\MusicianProfiler\Audio\AudioFileReaderInterface;
use Mavrck\MusicianProfiler\Audio\GetId3AudioFileReader;
use Mavrck\MusicianProfiler\Audio\TagResolver;
use Mavrck\MusicianProfiler\Config\ProfilerConfig;
use Mavrck\MusicianProfiler\Download\FileDownloaderInterface;
use Mavrck\MusicianProfiler\Download\HttpFileDownloader;
use Mavrck\MusicianProfiler\Download\UrlPolicy;
use Mavrck\MusicianProfiler\Exception\DownloadFailedException;
use Mavrck\MusicianProfiler\Exception\UrlNotAllowedException;
use Mavrck\MusicianProfiler\Content\ContentClassifier;
use Mavrck\MusicianProfiler\Exception\UnreadableFileException;
use Mavrck\MusicianProfiler\Exception\UnsupportedFormatException;
use Mavrck\MusicianProfiler\Name\FilenameParser;
use Mavrck\MusicianProfiler\Name\TrackNameParser;

final readonly class MusicianProfiler
{
    private TrackNameParser $names;

    private FilenameParser $filenames;

    private TrackProfileFactory $profiles;

    private TrackLookup $lookup;

    private FileDownloaderInterface $downloader;

    public function __construct(
        private ProfilerConfig $config = new ProfilerConfig(),
        private AudioFileReaderInterface $reader = new GetId3AudioFileReader(),
        ?ClientInterface $httpClient = null,
        ?CacheInterface $cache = null,
        ?FileDownloaderInterface $downloader = null,
    ) {
        $this->names = new TrackNameParser();
        $this->filenames = new FilenameParser($this->names);
        $this->downloader = $downloader ?? new HttpFileDownloader(
            new UrlPolicy($config->allowedHosts),
            $config->maxFileSize,
            $config->maxDownloadTime,
            $config->userAgent,
        );
        $this->profiles = new TrackProfileFactory($config, $this->names);
        $this->lookup = new TrackLookup($config, $this->sources($httpClient, $cache), $this->profiles);
    }

    /**
     * @param string|null $originalFilename The real name of an upload or download saved under a temporary one.
     *
     * @throws UnreadableFileException
     * @throws UnsupportedFormatException
     */
    public function fromFile(string $path, ?string $originalFilename = null): TrackProfile
    {
        $file = $this->reader->read($path, $this->config->includeEmbeddedArtwork);
        $tags = new TagResolver($file);
        [$artist, $title] = $this->fillGaps($tags->artist(), $tags->title(), $originalFilename ?? $path);
        [$trackNumber, $trackTotal] = $tags->trackPosition();

        return $this->profiles->create(
            artist: $artist,
            title: $title,
            album: $tags->album(),
            details: [
                'isrc' => $tags->isrc(),
                'genre' => $tags->genre(),
                'label' => $tags->label(),
                'year' => $tags->year(),
                'trackNumber' => $trackNumber,
                'trackTotal' => $trackTotal,
                'classification' => new ContentClassifier($this->config)->classify($file),
                'file' => $file,
            ],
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

    public function fromText(string $artist, string $title, ?string $album = null): TrackProfile
    {
        if ($this->names->tidy($artist) === '' || $this->names->tidy($title) === '') {
            throw new InvalidArgumentException('Both an artist and a title are required.');
        }

        return $this->profiles->create($artist, $title, $album);
    }

    /**
     * Accepts "Artist - Title", the form most streams use for what is playing now.
     */
    public function fromString(string $text): TrackProfile
    {
        if ($this->names->tidy($text) === '') {
            throw new InvalidArgumentException('The text is empty.');
        }

        $parts = $this->names->split($text);

        return $this->profiles->create($parts['artist'], $parts['title'], null);
    }

    /**
     * @return array{string|null, string|null}
     */
    private function fillGaps(?string $artist, ?string $title, string $filename): array
    {
        if ($artist !== null && $title !== null) {
            return [$artist, $title];
        }

        if ($title !== null) {
            $parts = $this->names->split($title);

            if ($parts['artist'] !== null) {
                return [$parts['artist'], $parts['title']];
            }
        }

        $guess = $this->filenames->parse($filename);

        if ($title === null) {
            return [$artist ?? $guess['artist'], $guess['title']];
        }

        // Only trust the filename's artist when it is clearly about the same track.
        $sameTitle = mb_strtolower($title) === mb_strtolower($guess['title'] ?? '');

        return [$sameTitle ? $guess['artist'] : null, $title];
    }

    /**
     * Looks a track up online, to improve its names and find links and artwork.
     *
     * A source that is unavailable is reported in the result, not thrown.
     *
     * @param string|null $country Two-letter code of the store to search, instead of the configured one.
     * @param bool $evenIfNotSong Look up jingles, ads and the like too.
     */
    public function lookUp(TrackProfile $track, ?string $country = null, bool $evenIfNotSong = false): LookupResult
    {
        return $this->lookup->find($track, $country, $evenIfNotSong);
    }

    /**
     * @return list<SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface>
     */
    private function sources(?ClientInterface $httpClient, ?CacheInterface $cache): array
    {
        $client = new JsonClient(
            $httpClient ?? new Client(['timeout' => 10, 'connect_timeout' => 5]),
            $this->config->userAgent,
            $this->config->maxWait,
        );

        $sources = array_map(static fn(SourceType|SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface $source) => match ($source) {
            SourceType::Itunes => new ItunesSource($client),
            SourceType::MusicBrainz => new MusicBrainzSource($client),
            SourceType::CoverArtArchive => new CoverArtArchiveSource($client),
            default => $source,
        }, $this->config->sources);

        if ($this->config->theAudioDbKey !== null && $this->config->theAudioDbKey !== '') {
            $sources[] = new TheAudioDbSource($client, $this->config->theAudioDbKey);
        }

        if ($cache === null) {
            return $sources;
        }

        $ttl = $this->config->cacheTtl;

        return array_map(static fn(SourceInterface|ArtworkSourceInterface|ArtistImageSourceInterface $source) => match (true) {
            $source instanceof SourceInterface => new CachedSource($source, $cache, $ttl),
            $source instanceof ArtworkSourceInterface => new CachedArtworkSource($source, $cache, $ttl),
            default => new CachedArtistImageSource($source, $cache, $ttl),
        }, $sources);
    }
}
