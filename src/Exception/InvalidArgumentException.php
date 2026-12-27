<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

/**
 * Thrown when a value passed to this package makes no sense, such as an empty title or a wrong setting.
 *
 * This is a mistake in the calling code or its input, so trying again does not help. It extends PHP's own
 * InvalidArgumentException, so code that catches that one works too.
 */
final class InvalidArgumentException extends \InvalidArgumentException implements TrackMetadataExceptionInterface {}
