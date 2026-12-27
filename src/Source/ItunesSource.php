<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Source;

use Mavrck\MusicianProfiler\Http\JsonClient;
use Mavrck\MusicianProfiler\Http\JsonData;
use Mavrck\MusicianProfiler\Link\ArtworkLink;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\Link\ServiceLink;

final readonly class ItunesSource implements SourceInterface
{
    private const string URL = 'https://itunes.apple.com/search';

    /** Apple allows about 20 calls a minute. */
    private const float INTERVAL = 3.0;

    private const int LARGE_ARTWORK = 600;

    public function __construct(
        private JsonClient $client,
    ) {}

    public function name(): string
    {
        return SourceType::Itunes->value;
    }

    public function search(TrackQuery $query): array
    {
        $data = new JsonData($this->client->get(self::URL, [
            'term' => "{$query->artist} {$query->title}",
            'media' => 'music',
            'entity' => 'song',
            'limit' => 25,
            'country' => $query->country,
        ], self::INTERVAL));

        return array_values(array_filter(array_map($this->candidate(...), $data->get('results')->items())));
    }

    public function complete(TrackCandidate $candidate): TrackCandidate
    {
        return $candidate;
    }

    private function candidate(JsonData $song): ?TrackCandidate
    {
        $id = $song->get('trackId')->text();
        $artist = $song->get('artistName')->text();
        $title = $song->get('trackName')->text();

        if ($id === null || $artist === null || $title === null) {
            return null;
        }

        $milliseconds = $song->get('trackTimeMillis')->number();
        $album = $song->get('collectionName')->text();
        $url = $song->get('trackViewUrl')->text();

        return new TrackCandidate(
            source: $this->name(),
            id: $id,
            artist: $artist,
            title: $title,
            album: $album === null ? null : preg_replace('/ - (Single|EP)$/', '', $album),
            duration: $milliseconds === null ? null : $milliseconds / 1000,
            year: (int) substr($song->get('releaseDate')->text() ?? '', 0, 4) ?: null,
            genre: $song->get('primaryGenreName')->text(),
            links: $url === null ? [] : [new ServiceLink(Service::AppleMusic, $this->withoutTracking($url), $this->name())],
            artwork: $this->artwork($song->get('artworkUrl100')->text()),
        );
    }

    private function withoutTracking(string $url): string
    {
        return preg_replace('/[?&]uo=\d+/', '', $url) ?? $url;
    }

    /**
     * @return list<ArtworkLink>
     */
    private function artwork(?string $url): array
    {
        if ($url === null) {
            return [];
        }

        $size = self::LARGE_ARTWORK;
        $large = str_replace('/100x100bb.', "/{$size}x{$size}bb.", $url);
        $artwork = [new ArtworkLink($url, 100, $this->name())];

        // Apple only documents the small size, so that one is always kept.
        return $large === $url ? $artwork : [new ArtworkLink($large, $size, $this->name()), ...$artwork];
    }
}
