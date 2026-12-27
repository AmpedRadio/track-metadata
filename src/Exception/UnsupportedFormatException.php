<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

final class UnsupportedFormatException extends RuntimeException implements TrackMetadataExceptionInterface {}
