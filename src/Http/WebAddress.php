<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

/**
 * Checks addresses from online services, before they are passed on as links or pictures.
 *
 * A page that shows an address as a link would run code from one that starts with "javascript:", even when it is
 * escaped. Browsers and PHP can also disagree about the site in an unusual address.
 */
final readonly class WebAddress
{
    /**
     * Whether this is an ordinary http or https address on a named site.
     *
     * Refuses user names, backslashes, spaces, quotes and IP addresses.
     */
    public static function isSafe(string $url): bool
    {
        return preg_match('~^https?://(?:[a-z0-9_-]+\.)+[a-z][a-z0-9-]*(?::\d{1,5})?(?:[/?#][^\s\\\\"\'<>`\x00-\x20\x7F]*)?$~iD', $url) === 1;
    }
}
