<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use RuntimeException;

final class UnreadableFileException extends RuntimeException implements TrackMetadataExceptionInterface {}
