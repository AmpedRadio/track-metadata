<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Name;

/**
 * Reads the code that identifies a recording, such as "USRC17607839".
 *
 * An ISRC has 12 characters: two letters, three letters or digits, and seven digits. Files and stations often
 * write it with dashes, or put something else in the field, so it is cleaned and checked before it is used.
 */
final readonly class IsrcParser
{
    /**
     * Accepts codes written with dashes, spaces or "ISRC" in front. Returns null when it is not a valid code.
     */
    public function parse(string $text): ?string
    {
        $code = preg_replace('/^ISRC|[\s:-]/', '', strtoupper(trim($text))) ?? '';

        return preg_match('/^[A-Z]{2}[A-Z0-9]{3}\d{7}$/D', $code) === 1 ? $code : null;
    }
}
