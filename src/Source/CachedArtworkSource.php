<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use Override;

/**
 * Remembers which artwork a source has. Failures are never remembered.
 *
 * TrackProfiler puts this around a source when it is given a cache. It behaves like the source it wraps.
 */
final readonly class CachedArtworkSource implements ArtworkSourceInterface
{
    public function __construct(
        private ArtworkSourceInterface $source,
        private SourceCache $cache,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    #[Override]
    public function name(): string
    {
        return $this->source->name();
    }

    #[Override]
    public function artwork(string $releaseGroupId): array
    {
        $key = $this->cache->key($this->name(), 'artwork', $releaseGroupId);
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return $this->normalizer->artworkFromArray($cached);
        }

        $artwork = $this->source->artwork($releaseGroupId);
        $this->cache->set($key, $this->normalizer->artworkToArray($artwork), isEmpty: $artwork === []);

        return $artwork;
    }
}
