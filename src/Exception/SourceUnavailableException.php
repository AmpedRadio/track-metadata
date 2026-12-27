<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

/**
 * Thrown by a source that could not answer, because it is down, busy or gave an answer that makes no sense.
 *
 * A lookup catches this, carries on with the other sources, and lists the message under `problems`. Custom
 * sources should throw it as well. Not finding a song is not a failure, and gives an empty result instead.
 */
final class SourceUnavailableException extends RuntimeException implements TrackMetadataExceptionInterface {}
