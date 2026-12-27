<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use Psr\SimpleCache\CacheInterface;

/**
 * Stores what sources answered, using keys and lifetimes that are the same for every kind of source.
 *
 * It works with any PSR-16 cache. An empty answer is kept for a shorter time, because a new song may be added
 * to a service later.
 */
final readonly class SourceCache
{
    /** Change this when the stored format changes, so that old entries are ignored. */
    private const string PREFIX = 'track_metadata.v5.';

    /** A song nobody knows today may have been added by tomorrow. */
    private const int LONGEST_EMPTY_TTL = 86_400;

    /**
     * @param int $ttl In seconds.
     */
    public function __construct(
        private CacheInterface $cache,
        private int $ttl,
    ) {}

    /**
     * PSR-16 only promises to accept letters, digits, "_" and "." in keys of up to 64 characters.
     */
    public function key(string $source, string $action, TrackQuery|TrackCandidate|string $subject): string
    {
        return self::PREFIX . hash('xxh128', serialize([$source, $action, $subject]));
    }

    /**
     * Returns null when nothing is stored, or when it has expired.
     */
    public function get(string $key): mixed
    {
        return $this->cache->get($key);
    }

    /**
     * @param bool $isEmpty Whether the source had nothing, which is remembered for a day at most.
     */
    public function set(string $key, mixed $value, bool $isEmpty = false): void
    {
        $this->cache->set($key, $value, $isEmpty ? min($this->ttl, self::LONGEST_EMPTY_TTL) : $this->ttl);
    }
}
