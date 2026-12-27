<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

/**
 * Reads values from decoded JSON without trusting its shape.
 */
final readonly class JsonData
{
    public function __construct(
        private mixed $data,
    ) {}

    public function get(string|int ...$path): self
    {
        $data = $this->data;

        foreach ($path as $key) {
            $data = is_array($data) ? ($data[$key] ?? null) : null;
        }

        return new self($data);
    }

    public function text(): ?string
    {
        $text = is_scalar($this->data) && ! is_bool($this->data) ? trim((string) $this->data) : '';

        return $text === '' ? null : $text;
    }

    public function number(): ?float
    {
        return is_numeric($this->data) ? (float) $this->data : null;
    }

    public function isTrue(): bool
    {
        return $this->data === true;
    }

    /**
     * @return list<self>
     */
    public function items(): array
    {
        return is_array($this->data)
            ? array_map(static fn(mixed $item): self => new self($item), array_values($this->data))
            : [];
    }
}
