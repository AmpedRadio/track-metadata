<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

/**
 * Thrown when a URL may not be fetched, before any request is made to it.
 *
 * This also happens when an allowed URL redirects to one that is not. Trying again does not help. Add the
 * host to `allowedHosts` if you trust it.
 */
final class UrlNotAllowedException extends RuntimeException implements TrackMetadataExceptionInterface {}
