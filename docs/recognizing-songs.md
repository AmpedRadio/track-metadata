# Recognizing songs by sound

When a file has no names, or you doubt them, AudD can identify it by listening to it. AudD is a paid service, so this only happens when you call `recognize()`.

```php
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\TrackProfiler;

$profiler = new TrackProfiler(new ProfilerConfig(auddToken: 'your-token'), cache: $cache);

$recognition = $profiler->recognize('/music/AUD0001.wav');

$recognition->status;  // Confirmed, Named, Conflict, Unknown, Unavailable or Skipped
$recognition->track;   // The profile, with missing names filled in
$recognition->heard;   // The song that was recognized, with its links
$recognition->problem; // Why AudD could not answer

$result = $profiler->lookUp($recognition->track);
```

- **Names are never replaced when the sound disagrees.** The status is then `Conflict`, so that a person can check. A file with no tags, whose name says nothing about the song, does get the recognized names.
- **About 15 seconds from the middle of the song are sent to AudD**, without the file's name. M4A, Ogg, Opus and WMA files cannot be cut, so those are sent whole, up to 9.5 MB.
- **Use a cache**, so that you pay once for each file.
- It needs a local file. Jingles and ads are not sent unless you pass `evenIfNotSong: true`.

To use another service, pass your own class that implements `RecognizerInterface` as `recognizer`. See [Choosing services](choosing-services.md#recognizing-songs-by-sound) for costs and terms.
