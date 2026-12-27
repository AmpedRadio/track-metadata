<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use NoDiscard;

/**
 * A recording a source suggested, with its names as the source wrote them.
 *
 * Only the source, ID, artist and title are required. Leave out what a source does not know. The more it
 * fills in, the better a match can be judged and the more a lookup can return.
 */
final readonly class TrackCandidate
{
    /**
     * @param string $source The source's name.
     * @param string $id The source's own ID for the recording.
     * @param string|null $note Extra detail, such as "live, 1986-07-12: Wembley Stadium".
     * @param bool $isOriginalAlbum Whether the album is known to be the one the recording first came out on.
     * @param string|null $releaseGroupId The MusicBrainz ID of the album whose cover suits the track, when known.
     * @param string|null $releaseId The MusicBrainz ID of one edition of that album.
     * @param string|null $artistId The MusicBrainz ID of the artist that was searched for, or else the first one credited.
     * @param float|null $duration In seconds.
     * @param list<string> $isrcs
     * @param list<ServiceLink> $links
     * @param list<ArtworkLink> $artwork
     * @param int $releaseCount How many releases it appears on. Breaks ties between equal matches.
     */
    public function __construct(
        public string $source,
        public string $id,
        public string $artist,
        public string $title,
        public ?string $note = null,
        public ?string $album = null,
        public bool $isOriginalAlbum = false,
        public ?string $releaseGroupId = null,
        public ?string $releaseId = null,
        public ?string $artistId = null,
        public ?float $duration = null,
        public ?int $year = null,
        public ?string $genre = null,
        public array $isrcs = [],
        public array $links = [],
        public array $artwork = [],
        public int $releaseCount = 0,
    ) {}

    /**
     * @param list<string> $isrcs
     * @param list<ServiceLink> $links
     */
    #[NoDiscard]
    public function withDetails(array $isrcs, array $links): self
    {
        return clone($this, ['isrcs' => $isrcs, 'links' => $links]);
    }
}
