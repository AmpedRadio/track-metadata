<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Lookup;

use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\TrackProfile;

final readonly class LookupResult
{
    /**
     * @param TrackProfile $track The profile, improved with what was found online.
     * @param TrackProfile $original The profile as it was before the lookup.
     * @param float $confidence How sure the best match is, or 0 when nothing matched.
     * @param list<ServiceLink> $links One per service.
     * @param list<ArtworkLink> $artwork The suggested one is first.
     * @param list<ArtistImage> $artistImages Pictures of the main artist, when a source for them is used.
     * @param list<TrackMatch> $matches The accepted match from each source, in order of preference.
     * @param list<TrackMatch> $candidates The likeliest suggestions from every source, best first.
     * @param array<string, string> $problems Why a source gave no answer, by source name.
     * @param string $country The country whose store was searched.
     * @param bool $skipped Whether the lookup was skipped because the file is not a song.
     */
    public function __construct(
        public TrackProfile $track,
        public TrackProfile $original,
        public string $country,
        public float $confidence = 0.0,
        public array $links = [],
        public array $artwork = [],
        public array $matches = [],
        public array $candidates = [],
        public array $problems = [],
        public bool $skipped = false,
        public array $artistImages = [],
    ) {}
}
