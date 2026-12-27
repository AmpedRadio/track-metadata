<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Source;

use Psr\SimpleCache\CacheInterface;

/**
 * Remembers what a source answered. Failures are never remembered.
 */
final readonly class CachedSource implements SourceInterface, LabelSourceInterface
{
    /** Change this when the stored format changes, so that old entries are ignored. */
    public const string PREFIX = 'musician_profiler.v4.';

    /** A song nobody knows today may have been added by tomorrow. */
    public const int LONGEST_EMPTY_TTL = 86_400;

    public function __construct(
        private SourceInterface $source,
        private CacheInterface $cache,
        private int $ttl,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    public function name(): string
    {
        return $this->source->name();
    }

    public function search(TrackQuery $query): array
    {
        $key = $this->key('search', $query);
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return array_values(array_filter(array_map($this->normalizer->fromArray(...), $cached)));
        }

        $candidates = $this->source->search($query);
        $ttl = $candidates === [] ? min($this->ttl, self::LONGEST_EMPTY_TTL) : $this->ttl;
        $this->cache->set($key, array_map($this->normalizer->toArray(...), $candidates), $ttl);

        return $candidates;
    }

    public function complete(TrackCandidate $candidate): TrackCandidate
    {
        $key = $this->key('complete', $candidate);
        $cached = $this->normalizer->fromArray($this->cache->get($key));

        if ($cached !== null) {
            return $cached;
        }

        $completed = $this->source->complete($candidate);
        $this->cache->set($key, $this->normalizer->toArray($completed), $this->ttl);

        return $completed;
    }

    public function label(string $releaseId): ?string
    {
        if (! $this->source instanceof LabelSourceInterface) {
            return null;
        }

        $key = $this->key('label', $releaseId);
        $cached = $this->cache->get($key);

        if (is_string($cached)) {
            return $cached === '' ? null : $cached;
        }

        $label = $this->source->label($releaseId);
        $this->cache->set($key, $label ?? '', $label === null ? min($this->ttl, self::LONGEST_EMPTY_TTL) : $this->ttl);

        return $label;
    }

    /**
     * PSR-16 only promises to accept letters, digits, "_" and "." in keys of up to 64 characters.
     */
    private function key(string $action, TrackQuery|TrackCandidate|string $subject): string
    {
        return self::PREFIX . hash('xxh128', serialize([$this->source->name(), $action, $subject]));
    }
}
