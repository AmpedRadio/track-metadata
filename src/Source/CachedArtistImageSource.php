<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use Psr\SimpleCache\CacheInterface;

/**
 * Remembers which pictures a source has. Failures are never remembered.
 */
final readonly class CachedArtistImageSource implements ArtistImageSourceInterface
{
    public function __construct(
        private ArtistImageSourceInterface $source,
        private CacheInterface $cache,
        private int $ttl,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    public function name(): string
    {
        return $this->source->name();
    }

    public function artistImages(string $artistId): array
    {
        $key = CachedSource::PREFIX . hash('xxh128', serialize([$this->source->name(), 'artist-images', $artistId]));
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return $this->normalizer->artistImagesFromArray($cached);
        }

        $images = $this->source->artistImages($artistId);
        $ttl = $images === [] ? min($this->ttl, CachedSource::LONGEST_EMPTY_TTL) : $this->ttl;
        $this->cache->set($key, $this->normalizer->artistImagesToArray($images), $ttl);

        return $images;
    }
}
