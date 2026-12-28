# Industry standards

Which music and radio standards this package works with, and what it takes from each one. Links and editions were checked on **27 December 2026**.

The package only reads. It never writes tags or changes a file, and it is not certified against any standard.

## At a glance

| Standard | What it is for | Support |
|---|---|---|
| [ISRC](https://isrc.ifpi.org/isrc-standard) (ISO 3901) | A code that identifies one recording | Read, checked, looked up |
| [AES46-2002](https://aes2.org/standards-store/?id=41), the cart chunk | Radio traffic data inside WAV files | Title, artist, cart and client IDs, category, classification, user text |
| [EBU Tech 3285](https://knowledgehub.ebu.ch/files/live/sites/tech/files/shared/tech/tech3285.pdf), Broadcast Wave | Production data inside WAV files | Description, originator, reference |
| RF64 (EBU Tech 3306) and BW64 ([ITU-R BS.2088](https://www.itu.int/rec/R-REC-BS.2088)) | WAV files over 4 GB | Read, with the same tags as other WAV files |
| [ID3v2](https://mutagen-specs.readthedocs.io/en/latest/id3/id3v2.4.0-frames.html) and ID3v1 | Tags in MP3, and often in MP2, AAC, WAV and AIFF | Read |
| [Vorbis comments](https://xiph.org/vorbis/doc/v-comment.html) | Tags in FLAC ([RFC 9639](https://www.rfc-editor.org/rfc/rfc9639.html)), Ogg and Opus ([RFC 7845](https://www.rfc-editor.org/rfc/rfc7845.html)) | Read |
| MP4 tags, as written by iTunes | Tags in M4A | Read. A common convention, not a formal standard |
| Windows Media tags (ASF) | Tags in WMA | Read. Microsoft's own format |
| RIFF INFO | Basic tags in WAV | Read |
| APE tags | Tags sometimes found in MP3 | Read |
| [MusicBrainz identifiers](https://musicbrainz.org/doc/MusicBrainz_Identifier) | Open IDs for artists, albums and recordings | Recording and album IDs are read from files. Used in lookups to find the exact song and to connect sources |
| [ISO 3166-1](https://www.iso.org/iso-3166-country-codes.html) alpha-2 | Two-letter country codes | Used to choose a store. The form is checked, not whether the country exists |
| "Artist - Title" text | The usual form of now playing text in internet streams | Accepted by `fromString()`. A convention, not a formal standard |

## Audio formats

| Format | Usual extension | Tags read | Note |
|---|---|---|---|
| MP3 | `.mp3` | ID3v2, ID3v1, APE | |
| MP2 | `.mp2` | ID3v2, ID3v1 | Common in radio. Also read inside WAV |
| AAC | `.aac` | ID3v2 | Often has no tags, so the filename is used |
| M4A | `.m4a` | MP4 tags | With AAC or Apple Lossless sound |
| FLAC | `.flac` | Vorbis comments | |
| WAV | `.wav` | Cart chunk, Broadcast Wave, RIFF INFO, ID3v2 | Includes RF64 and BW64, for files over 4 GB |
| AIFF | `.aiff`, `.aif` | ID3v2 | |
| Ogg Vorbis | `.ogg` | Vorbis comments | |
| Opus | `.opus` | Vorbis comments | |
| FLAC in Ogg | `.oga` | Vorbis comments | |
| WMA | `.wma` | Windows Media tags | |

The format is found by looking inside the file, so a wrong extension does not matter. Video files are refused, even when they use one of these containers, such as MP4 or Windows Media.

## How each one is used

### ISRC

An ISRC has 12 characters: two letters, three letters or digits, then seven digits.

- Dashes, spaces and a leading "ISRC" are removed, so `ISRC us-rc1-76-07839` becomes `USRC17607839`.
- Anything that does not fit the pattern is left out, because files can hold junk in this field.
- A lookup asks MusicBrainz for the code before it searches by name. The match still needs a similar artist or title, because files can carry the wrong code.
- WAV files are a special case. The RIFF INFO field called `ISRC` means "source supplier", so it is not read as a recording code.

### MusicBrainz identifiers

Tagging software such as MusicBrainz Picard stores these in files.

- A lookup asks MusicBrainz for the recording's ID first, then the ISRC, then the names. Files can carry the wrong one, so a match by ID still needs a similar artist or title. A match by ISRC needs both, unless one of them is in another alphabet.
- The album's ID picks the exact edition, and so its cover and record label.
- Most tags call the recording's ID the "track ID". The "release track ID" is something else, and is not used.
- Other MusicBrainz IDs, such as the artist's, stay available in `$track->file->tags`.

### AES46, the cart chunk

Radio automation systems use this chunk to label audio.

- Its title and artist are preferred over every other tag, because the station's own system wrote them.
- The category and classification decide whether a file is a song. The default list follows the category names and short forms suggested in annex A, such as `MUS` for music and `JIN` for jingles.
- Stations may use their own categories, so the lists can be changed with `songCategories` and `notSongCategories`. A category that is on neither list counts as unknown, and is looked up as normal.
- Dates, timers and level references are not read.

We work from the 2002 edition. Standards shops list it as last confirmed in 2008, and we found no newer one.

### Broadcast Wave

The `bext` chunk has no title field. Many systems put "Artist - Title" in its description, but it can hold any text. It is therefore used last, when nothing else gives a title.

Loudness values, time references and coding history are not read.

### RF64 and BW64

These are WAV files with 64-bit sizes, used for long recordings.

- Tags are found before and after the sound. The sound itself is skipped, so a large file is read as quickly as a small one.
- The data about loudspeakers and sound objects that BW64 can hold is not read.
- `fromUrl()` refuses files over 200 MB unless you raise `maxFileSize`.

### File tags

When a file has several kinds of tags, the first one with a usable value wins:

1. Cart chunk
2. ID3v2
3. Vorbis comments
4. MP4 tags
5. Windows Media tags
6. APE tags
7. RIFF INFO
8. ID3v1, which cuts text off at 30 characters
9. Broadcast Wave description

Every original value stays available in `$track->file->tags`, so you can make your own choice.

| Detail | Where it comes from |
|---|---|
| Artist, title, album | The matching tag. WAV files keep the album in RIFF INFO's `product` |
| ISRC | `TSRC` in ID3v2, `ISRC` in Vorbis comments and MP4 tags, `WM/ISRC` in Windows Media tags |
| MusicBrainz recording | The `UFID` frame in ID3v2, `MUSICBRAINZ_TRACKID` in Vorbis comments, `MusicBrainz Track Id` in MP4 tags, `MusicBrainz/Track Id` in Windows Media tags |
| MusicBrainz album | `MUSICBRAINZ_ALBUMID`, `MusicBrainz Album Id` or `MusicBrainz/Album Id` |
| Record label | `label`, `organization` or `publisher` |
| Year | The first year from 1800 to 2099 found in the date fields |
| Song or not | Cart category and classification, then genre and grouping, and the category in Windows Media tags |

## Not supported

| Standard or format | What happens |
|---|---|
| Other audio formats, such as WavPack, AC-3 and Matroska audio | Refused with an `UnsupportedFormatException` |
| Private data from automation systems, such as AudioVault's `av10` chunk | Ignored. The file's other tags are still read |
| Reading a live stream, such as Icecast or SHOUTcast | Pass the text to `fromString()` yourself |
| ISWC (songs as written works), UPC and EAN (albums) | Not read or returned |
| [DDEX](https://ddex.net/) messages | Not read |
| RDS, RadioDNS and other broadcast text systems | Outside this package. Use its results to fill them |
