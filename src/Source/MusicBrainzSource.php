<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Source;

use Mavrck\MusicianProfiler\Http\JsonClient;
use Mavrck\MusicianProfiler\Http\JsonData;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\Link\ServiceLink;
use Mavrck\MusicianProfiler\Name\VersionType;

final readonly class MusicBrainzSource implements SourceInterface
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
    ) {}

    public function name(): string
    {
        return SourceType::MusicBrainz->value;
    }

    public function search(TrackQuery $query): array
    {
        if ($query->isrc !== null) {
            $data = $this->client->get(self::URL . "isrc/{$query->isrc}", [
                'inc' => 'artist-credits+releases+isrcs',
                'fmt' => 'json',
            ], self::INTERVAL);
            $candidates = $this->candidates(new JsonData($data));

            if ($candidates !== []) {
                return $candidates;
            }
        }

        return $this->candidates(new JsonData($this->client->get(self::URL . 'recording', [
            'query' => $this->searchText($query),
            'limit' => 100,
            'fmt' => 'json',
        ], self::INTERVAL)));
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
    private function candidates(JsonData $data): array
    {
        return array_values(array_filter(array_map($this->candidate(...), $data->get('recordings')->items())));
    }

    private function candidate(JsonData $recording): ?TrackCandidate
    {
        $id = $recording->get('id')->text();
        $title = $recording->get('title')->text();
        $artist = '';

        foreach ($recording->get('artist-credit')->items() as $credit) {
            $artist .= $credit->get('name')->text() . $this->joinPhrase($credit);
        }

        if ($id === null || $title === null || $artist === '') {
            return null;
        }

        $milliseconds = $recording->get('length')->number();
        $releases = $recording->get('releases')->items();

        return new TrackCandidate(
            source: $this->name(),
            id: $id,
            artist: $artist,
            title: $title,
            note: $recording->get('disambiguation')->text(),
            album: $this->album($releases),
            duration: $milliseconds === null ? null : $milliseconds / 1000,
            year: (int) substr($recording->get('first-release-date')->text() ?? '', 0, 4) ?: null,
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
    private function album(array $releases): ?string
    {
        $best = null;
        $bestRank = null;

        foreach ($releases as $release) {
            $title = $release->get('title')->text();

            if ($title === null) {
                continue;
            }

            $rank = [
                $release->get('release-group', 'secondary-types')->items() === [] ? 0 : 1,
                $release->get('release-group', 'primary-type')->text() === 'Album' ? 0 : 1,
                $release->get('date')->text() ?? '9999',
            ];

            if ($bestRank === null || $rank < $bestRank) {
                [$best, $bestRank] = [$title, $rank];
            }
        }

        return $best;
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
