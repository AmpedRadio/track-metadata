<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

/**
 * Reads values from decoded JSON without trusting its shape.
 *
 * Online services can leave out fields or change them. Instead of failing, a missing value or one of the
 * wrong type gives null, or an empty list:
 *
 *     $data->get('artist-credit', 0, 'name')->text();
 */
final readonly class JsonData
{
    private const float LARGEST_EXACT = 2.0 ** 53;

    public function __construct(
        private mixed $data,
    ) {}

    /**
     * Follows a path of keys. A path that does not exist gives an object without a value, never an error.
     */
    public function get(string|int ...$path): self
    {
        $data = $this->data;

        foreach ($path as $key) {
            $data = is_array($data) ? ($data[$key] ?? null) : null;
        }

        return new self($data);
    }

    /**
     * The value as trimmed text, or null when it is empty or not text or a number.
     */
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

    /**
     * The value as the address of a web page or picture, or null when it is not a safe one.
     */
    public function url(): ?string
    {
        $url = $this->text();

        return $url !== null && WebAddress::isSafe($url) ? $url : null;
    }

    /**
     * The value as a number, or null when it is not one. Numbers written as text count.
     */
    public function number(): ?float
    {
        $number = is_numeric($this->data) ? (float) $this->data : null;

        // JSON can hold numbers that are too large for PHP, which become infinite.
        return $number !== null && is_finite($number) ? $number : null;
    }

    /**
     * The value as a whole number, with any decimals cut off. Numbers too large to be exact give null.
     */
    public function integer(): ?int
    {
        $number = $this->number();

        return $number === null || abs($number) > self::LARGEST_EXACT ? null : (int) $number;
    }

    /**
     * The year at the start of a date, such as 1999 in "1999-06-15".
     */
    public function year(): ?int
    {
        return preg_match('/^[1-9]\d{3}/', $this->text() ?? '', $match) === 1 ? (int) $match[0] : null;
    }

    /**
     * Whether the value is exactly true. Text such as "true" does not count.
     */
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
