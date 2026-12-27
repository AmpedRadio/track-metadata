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

    /**
     * Text exactly as it was sent, for when spaces at the ends matter.
     */
    public function untrimmedText(): string
    {
        return is_string($this->data) ? $this->data : '';
    }

    public function number(): ?float
    {
        return is_numeric($this->data) ? (float) $this->data : null;
    }

    public function integer(): ?int
    {
        $number = $this->number();

        return $number === null ? null : (int) $number;
    }

    /**
     * The year at the start of a date, such as 1999 in "1999-06-15".
     */
    public function year(): ?int
    {
        return preg_match('/^[1-9]\d{3}/', $this->text() ?? '', $match) === 1 ? (int) $match[0] : null;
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

    /**
     * Converts every item, and leaves out the ones that give null.
     *
     * @template TResult
     *
     * @param callable(self): (TResult|null) $convert
     *
     * @return list<TResult>
     */
    public function map(callable $convert): array
    {
        $results = [];

        foreach ($this->items() as $item) {
            $result = $convert($item);

            if ($result !== null) {
                $results[] = $result;
            }
        }

        return $results;
    }

    /**
     * @return list<string>
     */
    public function texts(): array
    {
        return $this->map(static fn(self $item): ?string => $item->text());
    }
}
