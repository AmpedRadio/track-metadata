<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Name\VersionType;
use Override;

/**
 * Searches MusicBrainz, an open music encyclopedia that needs no key.
 *
 * It supplies ISRCs, the album a song first came out on, links to other services, and the IDs that the Cover
 * Art Archive and TheAudioDB need. When a file names its recording by MusicBrainz ID, that is tried first, and
 * then the ISRC.
 *
 * Searches bring back most details. The links need a second request, which `complete()` makes for the best
 * match only, because MusicBrainz allows one call a second.
 */
final readonly class MusicBrainzSource implements SourceInterface, LabelSourceInterface
{
    private const string URL = 'https://musicbrainz.org/ws/2/';

    /** MusicBrainz allows one call a second. */
    private const float INTERVAL = 1.1;

    /** Words in a recording's note that mark a version, with the versions they can belong to. */
    private const array VERSION_WORDS = [
        'live' => [VersionType::Live],
        'karaoke' => [VersionType::Karaoke],
        'mix' => [VersionType::Remix, VersionType::Extended, VersionType::RadioEdit],
        'demo' => [VersionType::Demo],
    ];

    public function __construct(
        private JsonClient $client,
        private MatchScorer $scorer = new MatchScorer(),
    ) {}

    #[Override]
    public function name(): string
    {
        return SourceType::MusicBrainz->value;
    }

    #[Override]
    public function search(TrackQuery $query): array
    {
        if ($query->musicBrainzRecordingId !== null) {
            $candidates = $this->find("rid:{$query->musicBrainzRecordingId}", $query);

            // A file can carry another song's ID. Searching by name can still find the right one.
            if (array_any($candidates, fn(TrackCandidate $candidate): bool => $this->scorer->score($query, $candidate) === 1.0)) {
                return $candidates;
            }
        }

        if ($query->isrc !== null) {
            $candidates = $this->find("isrc:{$this->quote($query->isrc)}", $query);

            if ($candidates !== []) {
                return $candidates;
            }
        }

        return $this->find($this->searchText($query), $query);
    }

    #[Override]
    public function complete(TrackCandidate $candidate): TrackCandidate
    {
        $data = new JsonData($this->client->get(self::URL . "recording/{$candidate->id}", query: [
            'inc' => 'url-rels+isrcs',
            'fmt' => 'json',
        ], interval: self::INTERVAL));
        $isrcs = $data->get('isrcs')->texts();

        return $candidate->withDetails(
            isrcs: $isrcs === [] ? $candidate->isrcs : $isrcs,
            links: $this->links($data->get('relations')),
        );
    }

    #[Override]
    public function label(string $releaseId): ?string
    {
        $data = new JsonData($this->client->get(self::URL . "release/{$releaseId}", query: [
            'inc' => 'labels',
            'fmt' => 'json',
        ], interval: self::INTERVAL));

        foreach ($data->get('label-info')->items() as $item) {
            $name = $item->get('label', 'name')->text();

            // MusicBrainz lists self-released albums under this name.
            if ($name !== null && $name !== '[no label]') {
                return $name;
            }
        }

        return null;
    }

    /**
     * @return list<TrackCandidate>
     */
    private function find(string $searchText, TrackQuery $query): array
    {
        $data = new JsonData($this->client->get(self::URL . 'recording', query: [
            'query' => $searchText,
            'limit' => 100,
            'fmt' => 'json',
        ], interval: self::INTERVAL));

        return $data->get('recordings')->map(fn(JsonData $recording): ?TrackCandidate => $this->candidate($recording, $query));
    }

    /**
     * Popular songs can have hundreds of live recordings, which would crowd out the original.
     */
    private function searchText(TrackQuery $query): string
    {
        $unwanted = array_keys(array_filter(
            self::VERSION_WORDS,
            static fn(array $types): bool => ! array_any($types, static fn(VersionType $type): bool => in_array($type, $query->versions, true)),
        ));
        $text = "recording:{$this->quote($query->title)} AND artist:{$this->quote($query->artist)} AND video:false";

        return $unwanted === [] ? $text : $text . ' NOT comment:(' . implode(' OR ', $unwanted) . ')';
    }

    private function quote(string $text): string
    {
        return '"' . addcslashes($text, '"\\') . '"';
    }

    private function candidate(JsonData $recording, TrackQuery $query): ?TrackCandidate
    {
        $id = $recording->get('id')->text();
        $title = $recording->get('title')->text();
        $artist = '';
        $credits = $recording->get('artist-credit')->items();

        foreach ($credits as $credit) {
            $artist .= $credit->get('name')->text() . $credit->get('joinphrase')->untrimmedText();
        }

        if ($id === null || $title === null || $artist === '') {
            return null;
        }

        $credited = array_find(
            $credits,
            fn(JsonData $credit): bool => $this->scorer->areSimilar($query->artist, $credit->get('name')->text() ?? ''),
        ) ?? array_first($credits);
        $milliseconds = $recording->get('length')->number();
        $releases = $recording->get('releases')->items();
        $year = $recording->get('first-release-date')->year();
        $tagged = $query->musicBrainzReleaseId === null ? null : array_find(
            $releases,
            static fn(JsonData $release): bool => $release->get('id')->text() === $query->musicBrainzReleaseId,
        );
        $album = $tagged ?? $this->album($releases);

        $pictured = $tagged ?? ($query->album === null ? $album : array_find($releases, fn(JsonData $release): bool => $this->scorer->isSameAlbum(
            $query->album,
            $release->get('title')->text() ?? '',
        )));
        $edition = $tagged ?? ($pictured === null ? null : $this->edition($pictured, $releases, $query->country));

        return new TrackCandidate(
            source: $this->name(),
            id: $id,
            artist: $artist,
            title: $title,
            note: $recording->get('disambiguation')->text(),
            album: $album?->get('title')->text(),
            isOriginalAlbum: $album !== null && $this->isOriginal($album, $year),
            releaseGroupId: $pictured?->get('release-group', 'id')->text(),
            releaseId: $edition?->get('id')->text(),
            artistId: $credited?->get('artist', 'id')->text(),
            duration: $milliseconds === null ? null : $milliseconds / 1000,
            year: $year,
            isrcs: $recording->get('isrcs')->texts(),
            releaseCount: count($releases),
        );
    }

    /**
     * Prefers the earliest regular album over singles, compilations and live albums.
     *
     * @param list<JsonData> $releases
     */
    private function album(array $releases): ?JsonData
    {
        $best = null;
        $bestRank = null;

        foreach ($releases as $release) {
            if ($release->get('title')->text() === null) {
                continue;
            }

            $rank = [
                $release->get('release-group', 'secondary-types')->items() === [] ? 0 : 1,
                $release->get('release-group', 'primary-type')->text() === 'Album' ? 0 : 1,
                $release->get('date')->text() ?? '9999',
            ];

            if ($bestRank === null || $rank < $bestRank) {
                [$best, $bestRank] = [$release, $rank];
            }
        }

        return $best;
    }

    /**
     * The same album as sold in the given country, since labels differ by country. Otherwise the album as it is.
     *
     * @param list<JsonData> $releases
     */
    private function edition(JsonData $album, array $releases, string $country): JsonData
    {
        $group = $album->get('release-group', 'id')->text();
        $editions = $group === null ? [] : array_filter(
            $releases,
            static fn(JsonData $release): bool => $release->get('release-group', 'id')->text() === $group
                && $release->get('country')->text() === $country,
        );
        usort($editions, static fn(JsonData $a, JsonData $b): int => ($a->get('date')->text() ?? '9999') <=> ($b->get('date')->text() ?? '9999'));

        return array_first($editions) ?? $album;
    }

    /**
     * Songs often come out as a single the year before their album. A longer gap means a reissue or collection.
     */
    private function isOriginal(JsonData $release, ?int $firstYear): bool
    {
        $year = $release->get('date')->year();

        return $year !== null
            && $firstYear !== null
            && $year - $firstYear <= 1
            && $release->get('release-group', 'primary-type')->text() === 'Album'
            && $release->get('release-group', 'secondary-types')->items() === [];
    }

    /**
     * @return list<ServiceLink>
     */
    private function links(JsonData $relations): array
    {
        $links = [];

        foreach ($relations->items() as $relation) {
            $url = $relation->get('url', 'resource')->text();
            $service = $url === null ? null : Service::fromUrl($url);

            if ($url !== null && $service !== null && ! $relation->get('ended')->isTrue()) {
                $links[$service->value] ??= new ServiceLink(service: $service, url: $url, source: $this->name());
            }
        }

        return array_values($links);
    }
}
