<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Recognition;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Source\CandidateNormalizer;
use AmpedRadio\TrackMetadata\Source\SourceCache;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use Override;

/**
 * Remembers what a file sounded like, because every request costs money. Failures are never remembered.
 *
 * TrackProfiler puts this around a recognizer when it is given a cache. The file's content is the key, so a copy
 * or a renamed file needs no new request, but a file whose tags were changed does.
 */
final readonly class CachedRecognizer implements RecognizerInterface
{
    public function __construct(
        private RecognizerInterface $recognizer,
        private SourceCache $cache,
        private CandidateNormalizer $normalizer = new CandidateNormalizer(),
    ) {}

    #[Override]
    public function name(): string
    {
        return $this->recognizer->name();
    }

    #[Override]
    public function recognize(string $path, AudioFile $file, string $country): ?TrackCandidate
    {
        $hash = hash_file('sha256', $path);

        if ($hash === false) {
            throw new UnreadableFileException("File does not exist or is not readable: {$path}");
        }

        $key = $this->cache->key($this->name(), 'recognize', "{$country} {$hash}");
        $cached = $this->cache->get($key);
        $candidate = $this->normalizer->fromArray($cached);

        // An empty list stands for a song the service does not know. Anything else is damaged, and asked again.
        if ($candidate !== null || $cached === []) {
            return $candidate;
        }

        $candidate = $this->recognizer->recognize($path, $file, $country);
        $this->cache->set($key, $candidate === null ? [] : $this->normalizer->toArray($candidate), isEmpty: $candidate === null);

        return $candidate;
    }
}
