# Looking songs up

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

iTunes, MusicBrainz and the Cover Art Archive are used by default, and need no key. TheAudioDB is off until you set `theAudioDbKey`. [Choosing services](choosing-services.md) compares them, with their costs, terms and suggested setups. You are responsible for following each service's terms. Set `userAgent` to your app's name and a way to reach you, because MusicBrainz asks for it.

A busy source is retried for up to `maxWait` seconds per request, so a lookup can take a while. Run it in the background when someone is waiting. Calls are paced within one PHP process only.

## Caching

Pass any PSR-16 cache to remember what the sources answered. A repeated song then needs no requests at all.

```php
$profiler = new TrackProfiler(cache: $cache);
```

Answers are kept for a week, or whatever `cacheTtl` says. A song that was not found is tried again after a day at most, and failures are never kept. Some services limit how long you may store their data, so check their terms.
