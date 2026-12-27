<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Recognition;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;

/**
 * A service that identifies a song by its sound.
 *
 * Implement this to use another service than AudD, and pass it as the `recognizer` setting. A recognizer only
 * reports what it heard. TrackRecognition decides what to do with it.
 */
interface RecognizerInterface
{
    /**
     * A short, unique name, used to say where a value came from.
     */
    public function name(): string;

    /**
     * @param string $path A local file that has been checked.
     * @param AudioFile $file What is known about it, such as its format and duration.
     * @param string $country Two-letter country code, for links to stores.
     *
     * @return TrackCandidate|null Null when the service does not know the song.
     *
     * @throws SourceUnavailableException when the service cannot answer
     */
    public function recognize(string $path, AudioFile $file, string $country): ?TrackCandidate;
}
