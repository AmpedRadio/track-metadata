# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [0.2.3] - 2026-12-28

### Changed

- The README is shorter. Its details have their own pages in `docs`.

## [0.2.2] - 2026-12-28

### Fixed

- A file with the ISRC of another song no longer gets that song as a certain match when only the artist or only the title agrees. A shorter form of the artist, such as "Kendrick", and names in another alphabet still count.
- Names that only differ in marks that make another letter are no longer the same, such as "ハハ" and "パパ" in Japanese. This also goes for Hindi, Thai and others.

## [0.2.1] - 2026-12-27

### Added

- `TrackNameParser::splitTitle()` finds the artist in a title, and knows that "Smooth - Live" is only a title.

### Fixed

- Find the artist in a file's title when it names a version too, such as "Santana - Smooth (Remix)".
- Recognize versions and featured artists before a long dash, such as "Smooth – Live".

## [0.2.0] - 2026-12-27

### Added

- Identify files by their sound with AudD, when given a token, or with a service of your own. Missing names are filled in, and names that disagree are reported.
- Read MP2, AAC and WMA files, and FLAC in Ogg.
- Read RF64 and BW64, the kinds of WAV file that can be over 4 GB.
- Read MusicBrainz recording and album IDs from files, and use them to find the exact recording and edition.

### Security

- Refuse unsupported formats before getID3 reads them. A tiny Windows Media file could use up all memory and end the PHP process. This affects 0.1.0.
- Limit how much of a file is read into memory at once.
- Limit the length of names that are split and compared. A very long one could keep PHP busy for minutes.
- Leave out links and pictures with unsafe addresses, such as `javascript:`, and recognize services more strictly.
- Keep the TheAudioDB key out of errors from every kind of HTTP client.

### Fixed

- Search MusicBrainz by name when a file carries another song's ISRC.
- Repair the names of tags that are not valid UTF-8, so that tags can always be stored as JSON.
- Report files that make getID3 fail as unreadable, instead of passing on its errors.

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

[0.2.3]: https://github.com/AmpedRadio/track-metadata/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/AmpedRadio/track-metadata/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/AmpedRadio/track-metadata/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/AmpedRadio/track-metadata/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/AmpedRadio/track-metadata/releases/tag/v0.1.0
