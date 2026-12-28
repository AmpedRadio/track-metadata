# Reading tracks

## From files and text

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

Supported formats: MP3, MP2, AAC, M4A, FLAC, WAV (including RF64 and BW64), AIFF, WMA, Opus, and Ogg with Vorbis or FLAC. Files are only read, never changed. See [Industry standards](standards.md) for details of each format and the tags and codes that are read, such as ISRC and the AES46 cart chunk.

## From URLs

```php
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\TrackProfiler;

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
