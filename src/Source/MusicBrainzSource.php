<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Name\VersionType;

final readonly class MusicBrainzSource implements SourceInterface, LabelSourceInterface
{
    private const string URL = 'https://musicbrainz.org/ws/2/';

    /** MusicBrainz allows one call a second. */
    private const float INTERVAL = 1.1;

    /** Words in a recording's note that mark a version, unless that version was asked for. */
    private const array VERSION_WORDS = [
        'live' => VersionType::Live,
        'karaoke' => VersionType::Karaoke,
        'mix' => VersionType::Remix,
        'demo' => VersionType::Demo,
    ];

    public function __construct(
        private JsonClient $client,
        private MatchScorer $scorer = new MatchScorer(),
    ) {}

    public function name(): string
    {
        return SourceType::MusicBrainz->value;
    }

    public function search(TrackQuery $query): array
    {
        if ($query->isrc !== null) {
            $candidates = $this->find("isrc:{$query->isrc}", $query);

            if ($candidates !== []) {
                return $candidates;
            }
        }

        return $this->find($this->searchText($query), $query);
    }

    /**
     * @return list<TrackCandidate>
     */
    private function find(string $searchText, TrackQuery $query): array
    {
        return $this->candidates(new JsonData($this->client->get(self::URL . 'recording', [
            'query' => $searchText,
            'limit' => 100,
            'fmt' => 'json',
        ], self::INTERVAL)), $query);
    }

    public function complete(TrackCandidate $candidate): TrackCandidate
    {
        $data = new JsonData($this->client->get(self::URL . "recording/{$candidate->id}", [
            'inc' => 'url-rels+isrcs',
            'fmt' => 'json',
        ], self::INTERVAL));

        return $candidate->withDetails(
            isrcs: $this->texts($data->get('isrcs')) ?: $candidate->isrcs,
            links: $this->links($data->get('relations')),
        );
    }

    public function label(string $releaseId): ?string
    {
        $data = new JsonData($this->client->get(self::URL . "release/{$releaseId}", ['inc' => 'labels', 'fmt' => 'json'], self::INTERVAL));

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
     * Popular songs can have hundreds of live recordings, which would crowd out the original.
     */
    private function searchText(TrackQuery $query): string
    {
        $unwanted = array_keys(array_filter(
            self::VERSION_WORDS,
            static fn(VersionType $type): bool => ! in_array($type, $query->versions, true),
        ));
        $text = "recording:{$this->quote($query->title)} AND artist:{$this->quote($query->artist)} AND video:false";

        return $unwanted === [] ? $text : $text . ' NOT comment:(' . implode(' OR ', $unwanted) . ')';
    }

    private function quote(string $text): string
    {
        return '"' . addcslashes($text, '"\\') . '"';
    }

    /**
     * @return list<TrackCandidate>
     */
    private function candidates(JsonData $data, TrackQuery $query): array
    {
        return array_values(array_filter(array_map(
            fn(JsonData $recording): ?TrackCandidate => $this->candidate($recording, $query),
            $data->get('recordings')->items(),
        )));
    }

    private function candidate(JsonData $recording, TrackQuery $query): ?TrackCandidate
    {
        $id = $recording->get('id')->text();
        $title = $recording->get('title')->text();
        $artist = '';
        $credits = $recording->get('artist-credit')->items();

        foreach ($credits as $credit) {
            $artist .= $credit->get('name')->text() . $this->joinPhrase($credit);
        }

        if ($id === null || $title === null || $artist === '') {
            return null;
        }

        $milliseconds = $recording->get('length')->number();
        $releases = $recording->get('releases')->items();
        $year = $this->year($recording->get('first-release-date'));
        $album = $this->album($releases);

        $pictured = $query->album === null ? $album : array_find($releases, fn(JsonData $release): bool => $this->scorer->isSameAlbum(
            $query->album,
            $release->get('title')->text() ?? '',
        ));

        return new TrackCandidate(
            source: $this->name(),
            id: $id,
            artist: $artist,
            title: $title,
            note: $recording->get('disambiguation')->text(),
            album: $album?->get('title')->text(),
            isOriginalAlbum: $album !== null && $this->isOriginal($album, $year),
            releaseGroupId: $pictured?->get('release-group', 'id')->text(),
            releaseId: $pictured === null ? null : $this->edition($pictured, $releases, $query->country)->get('id')->text(),
            artistId: $credits[0]->get('artist', 'id')->text(),
            duration: $milliseconds === null ? null : $milliseconds / 1000,
            year: $year,
            isrcs: $this->texts($recording->get('isrcs')),
            releaseCount: count($releases),
        );
    }

    /**
     * Text between two artist names, such as " feat. ", where the spaces matter.
     */
    private function joinPhrase(JsonData $credit): string
    {
        $phrase = $credit->get('joinphrase')->text();

        return match (true) {
            $phrase === null => '',
            $phrase === ',' => ', ',
            default => " {$phrase} ",
        };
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

        return $editions[0] ?? $album;
    }

    /**
     * Songs often come out as a single the year before their album. A longer gap means a reissue or collection.
     */
    private function isOriginal(JsonData $release, ?int $firstYear): bool
    {
        $year = $this->year($release->get('date'));

        return $year !== null
            && $firstYear !== null
            && $year - $firstYear <= 1
            && $release->get('release-group', 'primary-type')->text() === 'Album'
            && $release->get('release-group', 'secondary-types')->items() === [];
    }

    private function year(JsonData $date): ?int
    {
        return (int) substr($date->text() ?? '', 0, 4) ?: null;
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
                $links[$service->value] ??= new ServiceLink($service, $url, $this->name());
            }
        }

        return array_values($links);
    }

    /**
     * @return list<string>
     */
    private function texts(JsonData $list): array
    {
        return array_values(array_filter(array_map(static fn(JsonData $item): ?string => $item->text(), $list->items())));
    }
}
