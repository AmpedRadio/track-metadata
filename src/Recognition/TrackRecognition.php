<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Recognition;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Audio\TagResolver;
use AmpedRadio\TrackMetadata\Content\ContentType;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\TrackVersion;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\TrackProfile;
use AmpedRadio\TrackMetadata\TrackProfileFactory;

/**
 * Has a file recognized by its sound, and compares the answer with the names it already has.
 *
 * Recognition can be wrong, and so can tags. Missing names are filled in, but names that disagree are never
 * replaced. The length is not used to compare, because services listen to a few seconds and often report another
 * edit of the same song. The album is left for a lookup to find, because services often name a collection.
 */
final readonly class TrackRecognition
{
    /** In seconds. A larger difference means another edit, which has its own ISRC. */
    private const float SAME_LENGTH = 15.0;

    public function __construct(
        private RecognizerInterface $recognizer,
        private TrackProfileFactory $profiles,
        private float $minimumConfidence,
        private MatchScorer $scorer = new MatchScorer(),
        private TrackNameParser $names = new TrackNameParser(),
    ) {}

    public function recognize(string $path, AudioFile $file, TrackProfile $track, string $country, bool $evenIfNotSong = false): RecognitionResult
    {
        if ($track->classification->type === ContentType::NotSong && ! $evenIfNotSong) {
            return new RecognitionResult(RecognitionStatus::Skipped, $track);
        }

        try {
            $heard = $this->recognizer->recognize($path, $file, $country);
        } catch (SourceUnavailableException $exception) {
            return new RecognitionResult(RecognitionStatus::Unavailable, $track, problem: $exception->getMessage());
        }

        if ($heard === null) {
            return new RecognitionResult(RecognitionStatus::Unknown, $track);
        }

        $title = $this->isPlaceholder($track, $heard) ? null : $track->title;

        if (! $this->agrees($track, $title, $heard)) {
            return new RecognitionResult(RecognitionStatus::Conflict, $track, $heard);
        }

        return $track->artist !== null && $title !== null
            ? new RecognitionResult(RecognitionStatus::Confirmed, $this->improve($track, $track->artist, $title, $heard), $heard)
            : new RecognitionResult(RecognitionStatus::Named, $this->improve($track, $heard->artist, $this->fullTitle($heard), $heard, hadTitle: $title !== null), $heard);
    }

    /**
     * Without tags the title is the file's name, which is often just a number, such as "AUD0001".
     */
    private function isPlaceholder(TrackProfile $track, TrackCandidate $heard): bool
    {
        return $track->artist === null
            && $track->title !== null
            && $track->file !== null
            && new TagResolver($track->file)->title() === null
            && ! $this->scorer->areSameName($track->title, $this->names->title($heard->title)->name);
    }

    /**
     * A missing name agrees with anything.
     */
    private function agrees(TrackProfile $track, ?string $title, TrackCandidate $heard): bool
    {
        $query = new TrackQuery(
            artist: $track->artist ?? $heard->artist,
            title: $title ?? $heard->title,
            featuredArtists: $track->featuredArtists,
            versions: $this->versions($track),
        );

        return $title === null
            // Without a title there is no version to compare either.
            ? $track->artist === null || $this->scorer->areSameArtist($query, $heard)
            : $this->scorer->score($query, $heard) >= $this->minimumConfidence;
    }

    private function improve(TrackProfile $track, string $artist, string $title, TrackCandidate $heard, bool $hadTitle = true): TrackProfile
    {
        $isSameRecording = (! $hadTitle || $this->scorer->isSameVersion($this->versions($track), $heard))
            && ($track->duration === null || $heard->duration === null || abs($track->duration - $heard->duration) <= self::SAME_LENGTH);

        return $this->profiles->rename(
            $track,
            artist: $artist,
            title: $title,
            album: $track->album,
            isrc: $track->isrc ?? ($isSameRecording ? array_first($heard->isrcs) : null),
            genre: $track->genre ?? $heard->genre,
            year: $track->year,
            keepVersions: $hadTitle,
        );
    }

    private function fullTitle(TrackCandidate $heard): string
    {
        return $heard->note === null ? $heard->title : "{$heard->title} ({$heard->note})";
    }

    /**
     * @return list<VersionType>
     */
    private function versions(TrackProfile $track): array
    {
        return array_map(static fn(TrackVersion $version): VersionType => $version->type, $track->versions);
    }
}
