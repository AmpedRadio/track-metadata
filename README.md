MusicianProfiler
================

Builds a comprehensive musician profile from a number of online sources.

> Early development: files and text can be profiled, but no online sources are implemented yet.

## Requirements

- PHP 8.5+

## Usage

```php
use Mavrck\MusicianProfiler\MusicianProfiler;

$profiler = new MusicianProfiler();

$track = $profiler->fromFile('/music/song.wav');
$track = $profiler->fromFile('/tmp/upload-8f3a', originalFilename: 'Santana - Smooth.mp3');
$track = $profiler->fromText('Santana', 'Smooth (feat. Rob Thomas) [Remastered]');
$track = $profiler->fromString('Santana - Smooth');

$track->displayArtist;   // "Santana feat. Rob Thomas"
$track->displayTitle;    // "Smooth"
$track->featuredArtists; // ["Rob Thomas"]
$track->versions;        // The version labels found, such as "Remastered"
$track->originalTitle;   // The title before cleanup
$track->classification;  // Song, not a song or unknown, and why
$track->file;            // Format, duration and every original tag
```

The display values are suggestions. The separate parts and the original values are always returned, so you can make your own choices.

Supported formats: MP3, FLAC, M4A, WAV, AIFF, Ogg Vorbis and Opus. Files are only read, never changed.

### Configuration

Pass a `ProfilerConfig` to change one or more settings. Anything you leave out keeps its default.

```php
use Mavrck\MusicianProfiler\Config\ProfilerConfig;
use Mavrck\MusicianProfiler\Config\FeaturedArtistPlacement;
use Mavrck\MusicianProfiler\Name\VersionType;

$profiler = new MusicianProfiler(new ProfilerConfig(
    hiddenVersions: [VersionType::Remaster, VersionType::RadioEdit],
    featuredArtistPlacement: FeaturedArtistPlacement::WithTitle,
    notSongCategories: [...ProfilerConfig::DEFAULT_NOT_SONG_CATEGORIES, 'imaging'],
    includeEmbeddedArtwork: true,
));
```

## Development

```bash
composer install
composer check    # validate, formatting, static analysis and tests
composer format   # fix formatting
```

## License

MIT. See [LICENSE](LICENSE).
