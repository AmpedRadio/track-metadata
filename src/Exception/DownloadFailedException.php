<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

/**
 * Thrown when an allowed file could not be downloaded.
 *
 * The server may be unreachable or answer with an error, redirect too often, or the file may take too long
 * or be too large. Trying again later can help.
 */
final class DownloadFailedException extends RuntimeException implements TrackMetadataExceptionInterface {}
