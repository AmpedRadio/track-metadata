<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use Psr\SimpleCache\CacheInterface;

/**
 * Remembers which artwork a source has. Failures are never remembered.
 */
final readonly class CachedArtworkSource implements ArtworkSourceInterface
{
    public function __construct(
        private ArtworkSourceInterface $source,
        private CacheInterface $cache,
        private int $ttl,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    public function name(): string
    {
        return $this->source->name();
    }

    public function artwork(string $releaseGroupId): array
    {
        $key = CachedSource::PREFIX . hash('xxh128', serialize([$this->source->name(), 'artwork', $releaseGroupId]));
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return $this->normalizer->artworkFromArray($cached);
        }

        $artwork = $this->source->artwork($releaseGroupId);
        $ttl = $artwork === [] ? min($this->ttl, CachedSource::LONGEST_EMPTY_TTL) : $this->ttl;
        $this->cache->set($key, $this->normalizer->artworkToArray($artwork), $ttl);

        return $artwork;
    }
}
