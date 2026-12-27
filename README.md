Track Metadata
==============

Builds clean track details, service links and artwork from audio files or text, for radio, streaming and now playing displays.

> Early development: settings and class names can still change before version 1.0.

## Requirements

- PHP 8.5+ with the `ctype` and `mbstring` extensions

## Installation

```bash
composer require ampedradio/track-metadata
```

## Usage

```php
use AmpedRadio\TrackMetadata\TrackProfiler;

$profiler = new TrackProfiler();

$track = $profiler->fromFile('/music/song.wav');
$track = $profiler->fromFile('/tmp/upload-8f3a', originalFilename: 'Santana - Smooth.mp3');
$track = $profiler->fromText('Santana', 'Smooth (feat. Rob Thomas) [Remastered]');
$track = $profiler->fromText('Santana', 'Smooth', album: 'Supernatural', duration: 294, year: 1999, label: 'Arista');
$track = $profiler->fromString('Santana - Smooth');

$track->displayArtist;   // "Santana feat. Rob Thomas"
$track->displayTitle;    // "Smooth"
$track->featuredArtists; // ["Rob Thomas"]
$track->versions;        // The version labels found, such as "Remastered"
$track->originalTitle;   // The title before cleanup
$track->classification;  // Song, not a song or unknown, and why
$track->file;            // Format, duration and every original tag
```

Text that mentions a station ID is marked as not a song. Change `notSongPhrases` to add your own phrases.

The display values are suggestions. The separate parts and the original values are always returned, so you can make your own choices.

Everything the package throws on purpose implements `TrackMetadataExceptionInterface`, so one `catch` covers it.

Supported formats: MP3, MP2, AAC, M4A, FLAC, WAV (including RF64 and BW64), AIFF, WMA, Opus, and Ogg with Vorbis or FLAC. Files are only read, never changed. See [Industry standards](docs/standards.md) for details of each format and the tags and codes that are read, such as ISRC and the AES46 cart chunk.

### Files from URLs

```php
$profiler = new TrackProfiler(new ProfilerConfig(
    allowedHosts: ['cdn.example.com', '*.my-station.example'],
));

$track = $profiler->fromUrl('https://cdn.example.com/music/song.flac');
```

No host is allowed until you list it, and redirects to other hosts are refused. The file is deleted once it has been read.

- `*.example.com` allows every subdomain, but not `example.com` itself.
- Other ports must be listed, such as `localhost:8000`.
- `maxFileSize` is 200 MB and `maxDownloadTime` is 60 seconds by default.

List only hosts you trust. If visitors can submit URLs, do not list `localhost` or internal hosts, because that would let them reach private services.

### Online lookups

```php
$result = $profiler->lookUp($track);

$result->track;      // The profile, with names improved and gaps filled
$result->original;   // The profile before the lookup
$result->confidence; // 0 to 1
$result->links;      // One link per service, such as Spotify or Apple Music
$result->artwork;    // Artwork URLs, the suggested one first
$result->artistImages; // Artist photos, logos and backgrounds, when TheAudioDB is on
$result->candidates; // Other possible matches, with their confidence
$result->problems;   // Sources that could not answer, and why
```

Files tagged with MusicBrainz IDs, by software such as MusicBrainz Picard, are matched by those IDs first.

When a track has no album, the album it first came out on is preferred over collections, and artwork is chosen to match.

Set `includeLabel` to `true` to look up the record label as well. It is off by default because it takes one more MusicBrainz request per song. The label is the one for your country's edition when it is known.

Links and artwork are only returned for matches at or above `minimumConfidence`. Files marked as not a song are skipped unless you pass `evenIfNotSong: true`. Use `country: 'GB'` to search another country's store for one lookup.

| Source | Good for | Needs a key | Terms to know |
|---|---|---|---|
| iTunes Search | Apple Music links, artwork, genre | No | About 20 calls a minute. Artwork must promote the music and sit near an Apple badge |
| MusicBrainz | ISRCs, original names, links to other services | No | 1 call a second. Commercial use needs a [MetaBrainz plan](https://metabrainz.org/supporters/account-type) |
| Cover Art Archive | Album covers, up to 1200 pixels | No | Needs MusicBrainz as a source, to find the album. Covers belong to their copyright holders |
| TheAudioDB | Artist photos, logos and backgrounds | Yes, set `theAudioDbKey` | Off until you add a key. Needs MusicBrainz as a source. You must credit TheAudioDB and may not alter logos. The free key is for development, so see their [plans](https://www.theaudiodb.com/pricing) and [terms](https://www.theaudiodb.com/docs_terms_of_use.php) |

See [Choosing services](docs/choosing-services.md) for costs, test results and suggested setups. You are responsible for following each service's terms. Set `userAgent` to your app's name and a way to reach you, because MusicBrainz asks for it.

A busy source is retried for up to `maxWait` seconds per request, so a lookup can take a while. Run it in the background when someone is waiting. Calls are paced within one PHP process only.

### Caching

Pass any PSR-16 cache to remember what the sources answered. A repeated song then needs no requests at all.

```php
$profiler = new TrackProfiler(cache: $cache);
```

Answers are kept for a week, or whatever `cacheTtl` says. A song that was not found is tried again after a day at most, and failures are never kept. Some services limit how long you may store their data, so check their terms.

### Configuration

Pass a `ProfilerConfig` to change one or more settings. Anything you leave out keeps its default.

```php
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Config\FeaturedArtistPlacement;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\SourceType;

$profiler = new TrackProfiler(new ProfilerConfig(
    hiddenVersions: [VersionType::Remaster, VersionType::RadioEdit],
    featuredArtistPlacement: FeaturedArtistPlacement::WithTitle,
    notSongCategories: [...ProfilerConfig::DEFAULT_NOT_SONG_CATEGORIES, 'imaging'],
    includeEmbeddedArtwork: true,
    sources: [SourceType::MusicBrainz, SourceType::CoverArtArchive, SourceType::Itunes],
    includeLabel: true,
    country: 'CA',
    minimumConfidence: 0.9,
    maxWait: 5.0,
    cacheTtl: 86_400,
    theAudioDbKey: 'your-key',
    userAgent: 'MyStation/1.0 (web@example.com)',
));
```

`sources` sets which services are used and in what order. It also accepts your own classes that implement `SourceInterface`, `ArtworkSourceInterface` for artwork only, or `ArtistImageSourceInterface` for artist pictures only. To use your own HTTP client, pass any PSR-18 client as `httpClient` to `TrackProfiler`.

## Development

```bash
composer install
composer check    # validate, formatting, strict static analysis and tests
composer format   # fix formatting
```

## Security

See [SECURITY.md](SECURITY.md) to report a problem privately, and for advice on using the package safely.

## License

MIT. See [LICENSE](LICENSE).
