# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Read MP2, AAC and WMA files, and FLAC in Ogg.
- Read RF64 and BW64, the kinds of WAV file that can be over 4 GB.
- Read MusicBrainz recording and album IDs from files, and use them to find the exact recording and edition.

### Fixed

- Search MusicBrainz by name when a file carries another song's ISRC.

## [0.1.0] - 2026-12-27

The first release. Settings and class names can still change before 1.0.

### Added

**Reading tracks**

- Read tags from MP3, FLAC, M4A, WAV, AIFF, Ogg Vorbis and Opus files, including cart and broadcast data in WAV files.
- Build a track profile from a file, from artist and title text, or from an "Artist - Title" string.
- Read files from URLs on hosts you allow, with limits on size and time.
- Separate featured artists and version labels from names, with settings for how they are displayed. The original values are always kept.
- Read the short forms radio stations use, such as "f/" and "w/" for featured artists, and text in the older Windows encoding.
- Clean and check ISRCs.
- Tell songs from jingles, ads and other station audio, using the categories in a file or phrases in text.

**Looking tracks up**

- Find better names, service links, artwork and ISRCs on iTunes and MusicBrainz, with a confidence score and other possible matches.
- Prefer the album a song first came out on, and tell apart different versions and similar titles.
- Add album covers from the Cover Art Archive.
- Add artist photos, logos and backgrounds from TheAudioDB, when given a key.
- Look up the record label when asked.
- Choose the sources and their order, or add your own.
- Pace calls to each service, retry when one is busy, and carry on when one is unavailable.
- Remember lookups in any PSR-16 cache.

**Using the package**

- Change any default through `ProfilerConfig`, which refuses settings that make no sense.
- Catch everything the package throws on purpose with `TrackMetadataExceptionInterface`.
- Guides to choosing services and to the industry standards that are supported.

[Unreleased]: https://github.com/AmpedRadio/track-metadata/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/AmpedRadio/track-metadata/releases/tag/v0.1.0
