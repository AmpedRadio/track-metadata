<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use Override;

/**
 * Searches Apple's iTunes Search API, which needs no key.
 *
 * It supplies Apple Music links, artwork, genre, album and year, but no ISRCs. It often names a collection as
 * the album, so that is never marked as the original one. Everything comes with the search, so `complete()`
 * has nothing to add. The country decides which store is searched.
 */
final readonly class ItunesSource implements SourceInterface
{
    private const string URL = 'https://itunes.apple.com/search';

    /** Apple allows about 20 calls a minute. */
    private const float INTERVAL = 3.0;

    private const int SMALL_ARTWORK = 100;

    private const int LARGE_ARTWORK = 600;

    public function __construct(
        private JsonClient $client,
    ) {}

    #[Override]
    public function name(): string
    {
        return SourceType::Itunes->value;
    }

    #[Override]
    public function search(TrackQuery $query): array
    {
        $data = new JsonData($this->client->get(self::URL, query: [
            'term' => "{$query->artist} {$query->title}",
            'media' => 'music',
            'entity' => 'song',
            'limit' => 25,
            'country' => $query->country,
        ], interval: self::INTERVAL));

        return $data->get('results')->map($this->candidate(...));
    }

    #[Override]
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
        $url = $song->get('trackViewUrl')->url();

        return new TrackCandidate(
            source: $this->name(),
            id: $id,
            artist: $artist,
            title: $title,
            album: $album === null ? null : preg_replace('/ - (Single|EP)$/', '', $album),
            duration: $milliseconds === null ? null : $milliseconds / 1000,
            year: $song->get('releaseDate')->year(),
            genre: $song->get('primaryGenreName')->text(),
            links: $url === null || Service::fromUrl($url) !== Service::AppleMusic ? [] : [new ServiceLink(
                service: Service::AppleMusic,
                url: $this->withoutTracking($url),
                source: $this->name(),
            )],
            artwork: $this->artwork($song->get('artworkUrl100')->url()),
        );
    }

    private function withoutTracking(string $url): string
    {
        return preg_replace('/(?<=\?)uo=\d+&|[?&]uo=\d+/', '', $url) ?? $url;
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
        $artwork = [new ArtworkLink(url: $url, size: self::SMALL_ARTWORK, source: $this->name())];

        // Apple only documents the small size, so that one is always kept.
        return $large === $url ? $artwork : [new ArtworkLink(url: $large, size: $size, source: $this->name()), ...$artwork];
    }
}
