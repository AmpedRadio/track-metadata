<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Config;

use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;

/**
 * A two-letter country code, such as "US" or "GB".
 */
final readonly class CountryCode
{
    public string $value;

    public function __construct(string $code)
    {
        if (preg_match('/^[a-z]{2}$/iD', $code) !== 1) {
            throw new InvalidArgumentException("A country must be a two-letter code such as \"US\", not \"{$code}\".");
        }

        $this->value = strtoupper($code);
    }
}
