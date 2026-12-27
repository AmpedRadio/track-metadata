<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use Mavrck\MusicianProfiler\Text\FeaturedArtistPlacement;
use Mavrck\MusicianProfiler\Text\VersionType;

final readonly class Options
{
    /**
     * @param list<VersionType> $hiddenVersions Version labels left out of the display title.
     * @param list<string> $notSongValues Category values that mark a file as not a song.
     * @param list<string> $songValues Category values that mark a file as a song.
     * @param bool $embeddedArtwork Whether to return the image data stored in a file.
     */
    public function __construct(
        public array $hiddenVersions = [VersionType::Remaster],
        public FeaturedArtistPlacement $featuredArtists = FeaturedArtistPlacement::WithArtist,
        public array $notSongValues = ContentClassifier::NOT_SONG_VALUES,
        public array $songValues = ContentClassifier::SONG_VALUES,
        public bool $embeddedArtwork = false,
    ) {}
}
