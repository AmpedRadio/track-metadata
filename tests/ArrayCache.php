<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests;

use DateInterval;
use InvalidArgumentException;
use Override;
use Psr\SimpleCache\CacheInterface;

/**
 * Its parameters have no types, so that it fits every version of PSR-16.
 */
final class ArrayCache implements CacheInterface
{
    /** @var array<string, mixed> */
    public array $values = [];

    /** @var array<string, int|DateInterval|null> */
    public array $ttls = [];

    #[Override]
    public function get($key, $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    #[Override]
    public function set($key, $value, $ttl = null): bool
    {
        $this->values[$key] = $value;
        $this->ttls[$key] = $ttl;

        return true;
    }

    #[Override]
    public function delete($key): bool
    {
        unset($this->values[$key]);

        return true;
    }

    #[Override]
    public function clear(): bool
    {
        $this->values = [];

        return true;
    }

    #[Override]
    public function getMultiple($keys, $default = null): iterable
    {
        foreach ($keys as $key) {
            yield $key => $this->get($key, $default);
        }
    }

    /**
     * @param iterable<mixed> $values
     */
    #[Override]
    public function setMultiple($values, $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('Cache keys must be text.');
            }

            $this->set($key, $value, $ttl);
        }

        return true;
    }

    #[Override]
    public function deleteMultiple($keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    #[Override]
    public function has($key): bool
    {
        return isset($this->values[$key]);
    }
}
