<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Source;

use Mavrck\MusicianProfiler\Exception\SourceUnavailableException;
use Mavrck\MusicianProfiler\Link\ArtistImage;

/**
 * A source that cannot search, but has pictures of artists that another source found.
 */
interface ArtistImageSourceInterface
{
    /**
     * A short, unique name, used to say where a value came from.
     */
    public function name(): string;

    /**
     * @param string $artistId The artist's MusicBrainz ID.
     *
     * @return list<ArtistImage>
     *
     * @throws SourceUnavailableException
     */
    public function artistImages(string $artistId): array;
}
