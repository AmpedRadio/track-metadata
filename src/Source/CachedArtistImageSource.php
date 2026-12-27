<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use Override;

/**
 * Remembers which pictures a source has. Failures are never remembered.
 *
 * TrackProfiler puts this around a source when it is given a cache. It behaves like the source it wraps.
 */
final readonly class CachedArtistImageSource implements ArtistImageSourceInterface
{
    public function __construct(
        private ArtistImageSourceInterface $source,
        private SourceCache $cache,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    #[Override]
    public function name(): string
    {
        return $this->source->name();
    }

    #[Override]
    public function artistImages(string $artistId): array
    {
        $key = $this->cache->key($this->name(), 'artist-images', $artistId);
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return $this->normalizer->artistImagesFromArray($cached);
        }

        $images = $this->source->artistImages($artistId);
        $this->cache->set($key, $this->normalizer->artistImagesToArray($images), isEmpty: $images === []);

        return $images;
    }
}
