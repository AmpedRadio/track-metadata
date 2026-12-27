<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Lookup;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use Closure;

/**
 * Lets a lookup carry on when a source is unavailable, and remembers why it was.
 *
 * Every call to a source goes through `attempt()`. One log is used per lookup, and becomes the `problems`
 * in its result. When a source fails more than once, the last message is kept.
 */
final class ProblemLog
{
    /** @var array<string, string> By source name. */
    public private(set) array $problems = [];

    /**
     * @template TResult
     *
     * @param Closure(): TResult $call
     * @param TResult $fallback Returned when the source is unavailable.
     *
     * @return TResult
     */
    public function attempt(string $source, Closure $call, mixed $fallback): mixed
    {
        try {
            return $call();
        } catch (SourceUnavailableException $exception) {
            $this->problems[$source] = $exception->getMessage();

            return $fallback;
        }
    }
}
