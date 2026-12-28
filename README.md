Track Metadata
==============

Builds clean track details, service links and artwork from audio files or text, for radio, streaming and now playing displays.

> Early development: settings and class names can still change before version 1.0.

- Reads tags from [all common audio formats](docs/standards.md#audio-formats), and never changes a file.
- Splits and cleans titles such as "Santana - Smooth (feat. Rob Thomas) [Remastered]", and always keeps the original text.
- Tells songs from ads, jingles and station IDs.
- Finds albums, artwork, ISRCs and links to music services.
- Recognizes songs by their sound, with a paid service.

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

$track = $profiler->fromFile('/music/song.mp3');
$track = $profiler->fromString('Santana - Smooth (feat. Rob Thomas) [Remastered]');

$track->displayArtist; // "Santana feat. Rob Thomas"
$track->displayTitle;  // "Smooth"

// Online, so run this in the background
$result = $profiler->lookUp($track);

$result->track->album;
$result->artwork;
$result->links;
```

The online services have their own limits and terms, and some need a paid plan for commercial use. Read [Choosing services](docs/choosing-services.md) before you go live.

## Documentation

- [Reading tracks](docs/reading-tracks.md): from files, text and URLs
- [Looking songs up](docs/looking-songs-up.md): albums, artwork and links, and caching
- [Choosing services](docs/choosing-services.md): costs, terms and suggested setups
- [Recognizing songs by sound](docs/recognizing-songs.md)
- [Configuration](docs/configuration.md): sources, countries, versions and more
- [Industry standards](docs/standards.md): audio formats, tags and codes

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
