<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Config;

use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;

/**
 * A two-letter country code, such as "US" or "GB".
 *
 * Accepts lowercase and stores uppercase. It checks the form of the code, not whether the country exists
 * or has a store.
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
