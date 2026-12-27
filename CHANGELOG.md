# Changelog

Notable changes to this project are documented here, following [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- Initial package structure.
- Read tags from MP3, FLAC, M4A, WAV, AIFF, Ogg Vorbis and Opus files, including cart and broadcast data in WAV files.
- Build a track profile from a file, from artist and title text, or from an "Artist - Title" string.
- Separate featured artists and version labels, with settings for how they are displayed.
- Tell songs from jingles, ads and other station audio using the categories in a file.
- Look tracks up on iTunes and MusicBrainz for better names, links, artwork and ISRCs, with a confidence score.
- Pace calls to each service, and retry when one is busy.
- Remember lookups in any PSR-16 cache.
- Read files from URLs on allowed hosts, with limits on size and time.
- Add album covers from the Cover Art Archive.
- Add artist photos, logos and backgrounds from TheAudioDB, when given a key.
- Match an artist named in a longer credit, such as Prince in "Prince & The Revolution".
- Add a guide to choosing services.
- Read "f/" and "w/" as featured artists, and leave out film notes and short years in titles.
- Recognise station IDs in text.
- Look up the record label when asked.
- Accept a duration, year, label and ISRC along with text.
- Keep a track's own version labels after a lookup, instead of the store's.
- Check settings and country codes, and throw an `InvalidArgumentException` when they make no sense.
- Clean and check ISRCs passed with text.
- Compare titles in non-Latin scripts by character, so that different songs no longer look alike.
- Add `TrackMetadataExceptionInterface`, which every exception implements.
- Tell apart songs whose titles differ by a number or an added word, such as "Pt. 1" and "Pt. 2".
- Only take an ISRC from the same version of a song, and artist pictures from the artist that was searched for.
- Read text in the older Windows encoding, and more ways of writing credits.
- Refuse malformed hosts and links that are not web addresses.
- Require Guzzle 7.19.1 or 8.8.1 and up, because older versions have known vulnerabilities.
