<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

/**
 * Thrown when a file is missing, damaged, not audio, or not on this computer.
 */
final class UnreadableFileException extends RuntimeException implements TrackMetadataExceptionInterface {}
