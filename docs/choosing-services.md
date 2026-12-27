# Choosing services

Which online services to use, what each one is good at, and what it costs. Prices, limits and terms were checked on **27 December 2026** and can change, so follow the links before you rely on them. This is a summary, not legal advice.

## In short

- Start with the defaults: iTunes, MusicBrainz and the Cover Art Archive. None of them needs a key.
- A commercial station should budget for a MetaBrainz plan, which covers MusicBrainz. It starts at $100 a month.
- Add TheAudioDB if you want pictures of artists.
- Always use a cache, and set `userAgent` to your app's name and a way to reach you.

## Compare the services

| Service | Strengths | Weaknesses | Key | Cost | Limit |
|---|---|---|---|---|---|
| iTunes Search | Apple Music links, artwork, genre, quick answers | No ISRCs or links to other services. Often names a collection as the album | No | Free | About 20 calls a minute |
| MusicBrainz | ISRCs, original albums, older and independent music, links to many services | Often busy. Many lesser-known songs have no links | No | Free for non-commercial use, otherwise from $100 a month | 1 call a second |
| Cover Art Archive | Covers of the original album, up to 1200 pixels | Needs MusicBrainz to find the album | No | Free | None published |
| TheAudioDB | Artist photos, logos and backgrounds | Needs MusicBrainz to find the artist | Yes | Free for development, otherwise from 8 a month, shown in both $ and € | 30 calls a minute free, 100 or more paid |

## Terms to know

**iTunes Search** ([terms](https://performance-partners.apple.com/search-api)): artwork may only be used to promote the music it belongs to, close to an Apple badge that links to the store.

**MusicBrainz** ([plans](https://metabrainz.org/supporters/account-type), [data license](https://musicbrainz.org/doc/About/Data_License), [limits](https://musicbrainz.org/doc/MusicBrainz_API/Rate_Limiting)): there are free tiers for personal use and for small non-profits. A non-profit with more than 10 staff, or a company with income, needs a commercial plan.

**Cover Art Archive** ([about](https://coverartarchive.org/)): covers belong to their copyright holders. Being able to link to one does not give you permission to use it.

**TheAudioDB** ([plans](https://www.theaudiodb.com/pricing), [terms](https://www.theaudiodb.com/docs_terms_of_use.php)): you must name it as the source, and logos may not be altered. The free key is for development projects. The terms do not say whether broadcasting is covered, so ask them if you are unsure.

## Recognizing songs by sound

AudD can identify a file by listening to it. It is separate from the services above, and is only used when you call `recognize()`.

| | AudD |
|---|---|
| Good for | Files with missing or wrong names |
| Less good for | Telling edits of one song apart, and local artists it does not know |
| Key | Yes, set `auddToken` |
| Cost | 300 free requests to try it, then from $5 a month with 1,000 requests, and $5 for each 1,000 more |
| Limit | None published |

**Terms** ([prices](https://audd.io/pricing/), [terms](https://audd.io/terms/)): results may be stored for use in your own products and services. Part of each song is sent to AudD, so check that you are allowed to share music that is not released yet.

It listens to a few seconds, so it can name another edit or a collection the song is on. That is why the album it gives is not used, and its ISRC only when the version and length fit.

We have only tried it with one song, in several file formats, and all were recognized. Try it with songs your station really plays before you rely on it.

## How they did in our test

We looked up 40 songs by artist and title on 27 December 2026, using each service alone.

| Music | Songs | iTunes | MusicBrainz |
|---|---|---|---|
| Hits | 6 | 6 | 6 |
| Older, from the 1920s to the 1960s | 10 | 10 | 10 |
| Independent | 10 | 8 | 10 |
| Smaller regional acts | 8 | 7 | 8 |
| World and other | 6 | 6 | 6 |
| **Total** | **40** | **37** | **40** |

A match means the artist and title agreed. We did not check that every match was the right recording, and 40 songs only give a rough idea.

| Found for the 40 songs | iTunes | MusicBrainz |
|---|---|---|
| ISRC | 0 | 35 |
| Apple Music link | 37 | 8 |
| Spotify link | 0 | 15 |
| Any service link | 37 | 20 |

MusicBrainz was busy at times. Some songs needed a second or third try, and in other tests it was unreachable for minutes. When that happens you still get what iTunes found, but no ISRC, Cover Art Archive covers or artist pictures.

In a separate check of 10 well-known and independent artists, TheAudioDB had a photo, logo and background for all 10.

## Suggested setups

The order of `sources` matters. The first match decides the artist and title, and its artwork comes first. When two services link to the same place, the first one's link is used.

### Trying it out, or a personal project

The defaults are enough. The later examples use the same three imports, and `$cache` is any PSR-16 cache.

```php
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\TrackProfiler;
use AmpedRadio\TrackMetadata\Source\SourceType;

$profiler = new TrackProfiler(new ProfilerConfig(
    userAgent: 'MyApp/1.0 (me@example.com)',
));
```

### A non-profit or community station

Use the defaults with a cache, and sign up for the MetaBrainz tier that fits you.

```php
$profiler = new TrackProfiler(new ProfilerConfig(
    userAgent: 'MyStation/1.0 (web@example.com)',
), cache: $cache);
```

### A commercial station

Get a MetaBrainz plan, and a paid TheAudioDB key if you want artist pictures.

```php
$profiler = new TrackProfiler(new ProfilerConfig(
    theAudioDbKey: 'your-key',
    userAgent: 'MyStation/1.0 (web@example.com)',
), cache: $cache);
```

### Mostly older, independent or regional music

Put MusicBrainz first, because it knew every song in our test.

```php
$profiler = new TrackProfiler(new ProfilerConfig(
    sources: [SourceType::MusicBrainz, SourceType::CoverArtArchive, SourceType::Itunes],
    userAgent: 'MyStation/1.0 (web@example.com)',
), cache: $cache);
```

### Without Apple's artwork rules

Leave iTunes out. Apple Music links are still returned when MusicBrainz has them.

```php
$profiler = new TrackProfiler(new ProfilerConfig(
    sources: [SourceType::MusicBrainz, SourceType::CoverArtArchive],
    userAgent: 'MyStation/1.0 (web@example.com)',
), cache: $cache);
```

### Without a MetaBrainz plan

Use iTunes alone. Apple's artwork rules still apply. You get Apple Music links, artwork and genre, but no ISRCs, other service links or artist pictures.

```php
$profiler = new TrackProfiler(new ProfilerConfig(
    sources: [SourceType::Itunes],
), cache: $cache);
```

## Tips

- **Run lookups in the background.** Most take 2 to 12 seconds the first time. With a cache, a repeat takes a fraction of a second.
- **Show songs before the lookup finishes.** The names from the file or stream are ready straight away.
- **Look at `problems`.** It tells a song nobody knows apart from a service that was down.
- **Share one process for batches.** Calls are paced within one PHP process, so several at once can go over a limit.
- **Check your own music.** Try 50 songs your station really plays before you pay for anything.
