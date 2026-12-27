<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Exception;

use Throwable;

/**
 * Everything this package throws on purpose implements this, so one catch covers it all.
 *
 *     try {
 *         $track = $profiler->fromFile($path);
 *     } catch (TrackMetadataExceptionInterface $exception) {
 *         // The file could not be used.
 *     }
 */
interface TrackMetadataExceptionInterface extends Throwable {}
