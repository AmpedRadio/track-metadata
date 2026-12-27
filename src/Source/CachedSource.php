<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use Override;

/**
 * Remembers what a source answered. Failures are never remembered.
 *
 * TrackProfiler puts this around a source when it is given a cache, so a song that is played again needs no
 * requests. Searches, details and labels are stored separately. A search is only reused for exactly the same
 * question, including the country.
 */
final readonly class CachedSource implements SourceInterface, LabelSourceInterface
{
    public function __construct(
        private SourceInterface $source,
        private SourceCache $cache,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    #[Override]
    public function name(): string
    {
        return $this->source->name();
    }

    #[Override]
    public function search(TrackQuery $query): array
    {
        $key = $this->cache->key($this->name(), 'search', $query);
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return $this->normalizer->candidatesFromArray($cached);
        }

        $candidates = $this->source->search($query);
        $this->cache->set($key, $this->normalizer->candidatesToArray($candidates), isEmpty: $candidates === []);

        return $candidates;
    }

    #[Override]
    public function complete(TrackCandidate $candidate): TrackCandidate
    {
        $key = $this->cache->key($this->name(), 'complete', $candidate);
        $cached = $this->normalizer->fromArray($this->cache->get($key));

        if ($cached !== null) {
            return $cached;
        }

        $completed = $this->source->complete($candidate);
        $this->cache->set($key, $this->normalizer->toArray($completed));

        return $completed;
    }

    #[Override]
    public function label(string $releaseId): ?string
    {
        if (! $this->source instanceof LabelSourceInterface) {
            return null;
        }

        $key = $this->cache->key($this->name(), 'label', $releaseId);
        $cached = $this->cache->get($key);

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $label = $this->source->label($releaseId);
        $this->cache->set($key, $label ?? '', isEmpty: $label === null);

        return $label;
    }
}
