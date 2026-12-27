<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use InvalidArgumentException;
use Mavrck\MusicianProfiler\Audio\AudioFile;
use Mavrck\MusicianProfiler\Audio\AudioFileReaderInterface;
use Mavrck\MusicianProfiler\Audio\GetId3AudioFileReader;
use Mavrck\MusicianProfiler\Audio\TagResolver;
use Mavrck\MusicianProfiler\Config\FeaturedArtistPlacement;
use Mavrck\MusicianProfiler\Config\ProfilerConfig;
use Mavrck\MusicianProfiler\Content\ContentClassification;
use Mavrck\MusicianProfiler\Content\ContentClassifier;
use Mavrck\MusicianProfiler\Exception\UnreadableFileException;
use Mavrck\MusicianProfiler\Exception\UnsupportedFormatException;
use Mavrck\MusicianProfiler\Name\FilenameParser;
use Mavrck\MusicianProfiler\Name\ParsedName;
use Mavrck\MusicianProfiler\Name\TrackNameParser;
use Mavrck\MusicianProfiler\Name\TrackVersion;

final readonly class MusicianProfiler
{
    private TrackNameParser $names;

    private FilenameParser $filenames;

    public function __construct(
        private ProfilerConfig $config = new ProfilerConfig(),
        private AudioFileReaderInterface $reader = new GetId3AudioFileReader(),
    ) {
        $this->names = new TrackNameParser();
        $this->filenames = new FilenameParser($this->names);
    }

    /**
     * @param string|null $originalFilename The real name of an upload or download saved under a temporary one.
     *
     * @throws UnreadableFileException
     * @throws UnsupportedFormatException
     */
    public function fromFile(string $path, ?string $originalFilename = null): TrackProfile
    {
        $file = $this->reader->read($path, $this->config->includeEmbeddedArtwork);
        $tags = new TagResolver($file);
        [$artist, $title] = $this->fillGaps($tags->artist(), $tags->title(), $originalFilename ?? $path);
        [$trackNumber, $trackTotal] = $tags->trackPosition();

        return $this->build(
            artist: $artist,
            title: $title,
            album: $tags->album(),
            details: [
                'isrc' => $tags->isrc(),
                'genre' => $tags->genre(),
                'label' => $tags->label(),
                'year' => $tags->year(),
                'trackNumber' => $trackNumber,
                'trackTotal' => $trackTotal,
                'classification' => new ContentClassifier($this->config)->classify($file),
                'file' => $file,
            ],
        );
    }

    public function fromText(string $artist, string $title, ?string $album = null): TrackProfile
    {
        if ($this->names->tidy($artist) === '' || $this->names->tidy($title) === '') {
            throw new InvalidArgumentException('Both an artist and a title are required.');
        }

        return $this->build($artist, $title, $album);
    }

    /**
     * Accepts "Artist - Title", the form most streams use for what is playing now.
     */
    public function fromString(string $text): TrackProfile
    {
        if ($this->names->tidy($text) === '') {
            throw new InvalidArgumentException('The text is empty.');
        }

        $parts = $this->names->split($text);

        return $this->build($parts['artist'], $parts['title'], null);
    }

    /**
     * @return array{string|null, string|null}
     */
    private function fillGaps(?string $artist, ?string $title, string $filename): array
    {
        if ($artist !== null && $title !== null) {
            return [$artist, $title];
        }

        if ($title !== null) {
            $parts = $this->names->split($title);

            if ($parts['artist'] !== null) {
                return [$parts['artist'], $parts['title']];
            }
        }

        $guess = $this->filenames->parse($filename);

        if ($title === null) {
            return [$artist ?? $guess['artist'], $guess['title']];
        }

        // Only trust the filename's artist when it is clearly about the same track.
        $sameTitle = mb_strtolower($title) === mb_strtolower($guess['title'] ?? '');

        return [$sameTitle ? $guess['artist'] : null, $title];
    }

    /**
     * @param array{isrc?: string|null, genre?: string|null, label?: string|null, year?: int|null, trackNumber?: int|null, trackTotal?: int|null, classification?: ContentClassification, file?: AudioFile} $details
     */
    private function build(?string $artist, ?string $title, ?string $album, array $details = []): TrackProfile
    {
        $parsedArtist = $this->names->artist($artist ?? '');
        $parsedTitle = $this->names->title($title ?? '');
        $featured = $this->unique([...$parsedArtist->featuredArtists, ...$parsedTitle->featuredArtists]);
        $album = $this->names->tidy($album ?? '');

        return new TrackProfile(
            ...$details,
            artist: $this->orNull($parsedArtist->name),
            title: $this->orNull($parsedTitle->name),
            album: $this->orNull($album),
            displayArtist: $this->orNull($this->display($parsedArtist->name, $featured, FeaturedArtistPlacement::WithArtist)),
            displayTitle: $this->orNull($this->displayTitle($parsedTitle, $featured)),
            originalArtist: $artist ?? '',
            originalTitle: $title ?? '',
            featuredArtists: $featured,
            versions: $parsedTitle->versions,
        );
    }

    /**
     * @param list<string> $featured
     */
    private function displayTitle(ParsedName $title, array $featured): string
    {
        $shown = array_filter(
            $title->versions,
            fn(TrackVersion $version): bool => ! in_array($version->type, $this->config->hiddenVersions, true),
        );
        $labels = array_map(static fn(TrackVersion $version): string => " ({$version->label})", $shown);

        return $this->display($title->name, $featured, FeaturedArtistPlacement::WithTitle) . implode('', $labels);
    }

    /**
     * @param list<string> $featured
     */
    private function display(string $name, array $featured, FeaturedArtistPlacement $placement): string
    {
        return $name === '' || $featured === [] || $this->config->featuredArtistPlacement !== $placement
            ? $name
            : $name . ' feat. ' . implode(', ', $featured);
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function unique(array $names): array
    {
        $unique = [];

        foreach ($names as $name) {
            $unique[mb_strtolower($name)] ??= $name;
        }

        return array_values($unique);
    }

    private function orNull(string $text): ?string
    {
        return $text === '' ? null : $text;
    }
}
