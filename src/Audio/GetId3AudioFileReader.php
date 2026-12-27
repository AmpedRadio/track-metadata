<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Audio;

use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Exception\UnsupportedFormatException;
use AmpedRadio\TrackMetadata\Name\TextDecoder;
use Error;
use Override;
use RuntimeException;

/**
 * Reads audio files with the getID3 library.
 *
 * It adds what getID3 leaves to its users:
 *
 * - Reads WAV files over 4 GB, with LargeWavReader.
 * - Refuses anything that is not a local file, and formats this package does not support, such as video.
 * - Protects getID3 from harmful files, with AudioOnlyGetId3 and WmaHeaderReader.
 * - Repairs text in WAV files, and text that is not UTF-8.
 * - Finds the MusicBrainz IDs in ID3 and Windows Media tags, which getID3 leaves out or mixes with other text.
 * - Keeps the radio data in WAV files apart from other tags, as `cart` (AES46) and `bext` (Broadcast Wave).
 *
 * A file with some damage is still accepted when its format and audio can be recognized.
 */
final readonly class GetId3AudioFileReader implements AudioFileReaderInterface
{
    private const array CART_FIELDS = ['title', 'artist', 'cut_id', 'client_id', 'category', 'classification', 'user_defined_text'];

    private const array BEXT_FIELDS = ['title', 'author', 'reference'];

    private const string MUSICBRAINZ_OWNER = 'http://musicbrainz.org';

    public function __construct(
        private TextDecoder $decoder = new TextDecoder(),
        private WmaHeaderReader $wmaHeaders = new WmaHeaderReader(),
        private LargeWavReader $largeWavs = new LargeWavReader(),
    ) {}

    #[Override]
    public function read(string $path, bool $withArtwork = false): AudioFile
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $path) === 1) {
            throw new UnreadableFileException("Only local files can be read, use fromUrl() for URLs: {$path}");
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new UnreadableFileException("File does not exist or is not readable: {$path}");
        }

        $info = $this->analyze($path);
        $format = $this->format($info, $path);
        $duration = $this->duration($info, $path);
        $pictures = $this->dig($info, 'comments', 'picture');
        $pictures = is_array($pictures) ? $pictures : [];

        return new AudioFile(
            format: $format,
            duration: $duration,
            tags: $this->tags($info),
            hasArtwork: $pictures !== [],
            artwork: $withArtwork ? $this->artwork($pictures) : [],
        );
    }

    /**
     * @return array<mixed>
     */
    private function analyze(string $path): array
    {
        $wmaHeader = $this->wmaHeaders->read($path);
        $largeWav = $this->largeWavs->read($path);
        $header = $wmaHeader ?? $largeWav?->header;

        try {
            $getId3 = new AudioOnlyGetId3(isCheckedWma: $wmaHeader !== null);
            $info = $header === null
                ? $getId3->analyze($path)
                : $getId3->analyze($path, strlen($header), '', $this->inMemory($header));

            return $largeWav === null ? $info : ['playtime_seconds' => $largeWav->duration ?? 0.0] + $info;
        } catch (Error $error) {
            // getID3 handles its own exceptions, but some damaged files make its code fail.
            throw new UnreadableFileException("The file is damaged: {$path}", previous: $error);
        }
    }

    /**
     * @return resource
     */
    private function inMemory(string $content)
    {
        $file = fopen('php://memory', 'w+b');

        if ($file === false) {
            throw new RuntimeException('Could not open a stream in memory.');
        }

        fwrite($file, $content);
        rewind($file);

        return $file;
    }

    /**
     * @param array<mixed> $info
     */
    private function duration(array $info, string $path): ?float
    {
        $duration = $this->dig($info, 'playtime_seconds');

        if (is_numeric($duration) && (float) $duration > 0.0 && is_finite((float) $duration)) {
            return (float) $duration;
        }

        // getID3 finds a duration of zero for FLAC in Ogg shorter than about a second.
        $samples = $this->dig($info, 'ogg', 'pageheader', 'eos', 'pcm_abs_position');
        $sampleRate = $this->dig($info, 'flac', 'STREAMINFO', 'sample_rate');

        if (is_int($samples) && $samples > 0 && is_int($sampleRate) && $sampleRate > 0) {
            return $samples / $sampleRate;
        }

        // getID3 finds no duration for valid Opus files shorter than about a second.
        if ($duration === null && $this->dig($info, 'audio', 'sample_rate') !== null) {
            return null;
        }

        throw new UnreadableFileException("No playable audio found in: {$path}");
    }

    /**
     * @param array<mixed> $info
     */
    private function format(array $info, string $path): AudioFormat
    {
        $container = $this->dig($info, 'fileformat');
        $codec = $this->dig($info, 'audio', 'dataformat');

        if (! is_string($container) || $container === '') {
            throw new UnreadableFileException("Not a recognized audio file: {$path}");
        }

        $isMp4 = in_array($container, ['mp4', 'quicktime'], true);
        // Audio-only files can report a width of zero.
        $hasVideo = ! in_array($this->dig($info, 'video', 'resolution_x'), [null, 0, 0.0], true);

        return match (true) {
            $container === 'mp3' => AudioFormat::Mp3,
            $container === 'mp2' => AudioFormat::Mp2,
            $container === 'aac' => AudioFormat::Aac,
            $container === 'flac' => AudioFormat::Flac,
            $container === 'wav' => AudioFormat::Wav,
            $container === 'aiff' => AudioFormat::Aiff,
            $container === 'ogg' && $codec === 'vorbis' => AudioFormat::OggVorbis,
            $container === 'ogg' && $codec === 'opus' => AudioFormat::Opus,
            $container === 'ogg' && $codec === 'flac' => AudioFormat::OggFlac,
            // Windows Media video uses the same container, and getID3 calls the oldest WMA files "asf".
            $container === 'asf' && in_array($codec, ['wma', 'asf'], true) && ! $hasVideo => AudioFormat::Wma,
            $isMp4 && $codec === 'mp4' && ! $hasVideo => AudioFormat::M4a,
            default => throw new UnsupportedFormatException("Unsupported file format \"{$container}\": {$path}"),
        };
    }

    /**
     * @param array<mixed> $info
     *
     * @return array<string, array<string, list<string>>>
     */
    private function tags(array $info): array
    {
        $tags = [];
        $found = $this->dig($info, 'tags');

        foreach (is_array($found) ? $found : [] as $type => $values) {
            foreach (is_array($values) ? $values : [] as $name => $value) {
                $tags[(string) $type][strtolower($this->decoder->decode((string) $name))] = $this->strings($value);
            }
        }

        $tags['id3v2'] = [...$tags['id3v2'] ?? [], ...$this->id3MusicBrainzIds($info)];
        $tags['asf'] = [...$tags['asf'] ?? [], ...$this->windowsMediaMusicBrainzIds($info)];

        // getID3 reads all WAV text as ISO-8859-1, which garbles UTF-8. Go back to the original bytes.
        foreach ($tags['riff'] ?? [] as $name => $values) {
            $tags['riff'][$name] = array_map(
                fn(string $value): string => $this->decoder->decode(mb_convert_encoding($value, 'ISO-8859-1', 'UTF-8')),
                $values,
            );
        }

        // getID3 mixes these into its "riff" tags, where they can't be told apart.
        $tags['cart'] = $this->fields($this->dig($info, 'riff', 'WAVE', 'cart', 0), self::CART_FIELDS);
        $tags['bext'] = $this->fields($this->dig($info, 'riff', 'WAVE', 'bext', 0), self::BEXT_FIELDS);

        return array_filter(array_map(array_filter(...), $tags));
    }

    /**
     * ID3 keeps the recording's ID in a frame of its own, and the others in free text frames that have a name.
     *
     * @param array<mixed> $info
     *
     * @return array<string, list<string>>
     */
    private function id3MusicBrainzIds(array $info): array
    {
        $ids = [];
        $frames = $this->dig($info, 'id3v2', 'UFID');
        $texts = $this->dig($info, 'tags', 'id3v2', 'text');

        foreach (is_array($frames) ? $frames : [] as $frame) {
            if ($this->dig($frame, 'ownerid') === self::MUSICBRAINZ_OWNER) {
                $ids['musicbrainz recording id'] = $this->strings($this->dig($frame, 'data'));
            }
        }

        foreach (is_array($texts) ? $texts : [] as $name => $value) {
            $name = strtolower($this->decoder->decode((string) $name));

            if (str_starts_with($name, 'musicbrainz ')) {
                $ids[$name] = $this->strings($value);
            }
        }

        return $ids;
    }

    /**
     * Windows Media tags name these "MusicBrainz/Track Id". The slash is replaced, to match the names in other files.
     *
     * @param array<mixed> $info
     *
     * @return array<string, list<string>>
     */
    private function windowsMediaMusicBrainzIds(array $info): array
    {
        $ids = [];
        $fields = $this->dig($info, 'asf', 'extended_content_description_object', 'content_descriptors');

        foreach (is_array($fields) ? $fields : [] as $field) {
            $name = strtolower($this->fromUtf16($this->dig($field, 'name')));

            if (str_starts_with($name, 'musicbrainz/')) {
                $ids[str_replace('/', ' ', $name)] = $this->strings($this->fromUtf16($this->dig($field, 'value')));
            }
        }

        return $ids;
    }

    private function fromUtf16(mixed $text): string
    {
        return is_string($text) ? mb_trim(mb_convert_encoding($text, 'UTF-8', 'UTF-16LE'), " \0") : '';
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, list<string>>
     */
    private function fields(mixed $chunk, array $names): array
    {
        $fields = [];

        foreach ($names as $name) {
            $fields[$name] = $this->strings($this->dig($chunk, $name));
        }

        return $fields;
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $value): array
    {
        $strings = [];

        foreach (is_array($value) ? $value : [$value] as $item) {
            if (! is_scalar($item)) {
                continue;
            }

            $text = mb_trim($this->decoder->decode((string) $item), " \t\n\r\0\x0B");

            if ($text !== '') {
                $strings[] = $text;
            }
        }

        return $strings;
    }

    /**
     * @param array<mixed> $pictures
     *
     * @return list<EmbeddedArtwork>
     */
    private function artwork(array $pictures): array
    {
        $artwork = [];

        foreach ($pictures as $picture) {
            $data = $this->dig($picture, 'data');
            $mimeType = $this->dig($picture, 'image_mime');

            // getID3 can list the same picture more than once.
            if (is_string($data) && $data !== '') {
                $artwork[md5($data)] = new EmbeddedArtwork(
                    mimeType: is_string($mimeType) ? $mimeType : 'application/octet-stream',
                    data: $data,
                );
            }
        }

        return array_values($artwork);
    }

    private function dig(mixed $data, string|int ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (! is_array($data) || ! array_key_exists($key, $data)) {
                return null;
            }

            $data = $data[$key];
        }

        return $data;
    }
}
