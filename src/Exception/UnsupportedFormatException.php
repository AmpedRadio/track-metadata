<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

/**
 * Thrown when a file was recognized, but is not one of the formats in AudioFormat, such as a video.
 */
final class UnsupportedFormatException extends RuntimeException implements TrackMetadataExceptionInterface {}
