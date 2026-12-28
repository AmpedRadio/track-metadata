# Configuration

Pass a `ProfilerConfig` to change one or more settings. Anything you leave out keeps its default.

```php
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Config\FeaturedArtistPlacement;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\SourceType;
use AmpedRadio\TrackMetadata\TrackProfiler;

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
    auddToken: 'your-token',
    userAgent: 'MyStation/1.0 (web@example.com)',
));
```

`sources` sets which services are used and in what order. It also accepts your own classes that implement `SourceInterface`, `ArtworkSourceInterface` for artwork only, or `ArtistImageSourceInterface` for artist pictures only. To use your own HTTP client, pass any PSR-18 client as `httpClient` to `TrackProfiler`.
