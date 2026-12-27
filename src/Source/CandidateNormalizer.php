<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Source;

use Mavrck\MusicianProfiler\Http\JsonData;
use Mavrck\MusicianProfiler\Link\ArtworkLink;
use Mavrck\MusicianProfiler\Link\Service;
use Mavrck\MusicianProfiler\Link\ServiceLink;

/**
 * Turns candidates into plain arrays and back, so that any cache can store them.
 */
final readonly class CandidateNormalizer
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(TrackCandidate $candidate): array
    {
        return [
            'source' => $candidate->source,
            'id' => $candidate->id,
            'artist' => $candidate->artist,
            'title' => $candidate->title,
            'note' => $candidate->note,
            'album' => $candidate->album,
            'isOriginalAlbum' => $candidate->isOriginalAlbum,
            'releaseGroupId' => $candidate->releaseGroupId,
            'duration' => $candidate->duration,
            'year' => $candidate->year,
            'genre' => $candidate->genre,
            'isrcs' => $candidate->isrcs,
            'links' => array_map(static fn(ServiceLink $link): array => [
                'service' => $link->service->value,
                'url' => $link->url,
                'source' => $link->source,
            ], $candidate->links),
            'artwork' => $this->artworkToArray($candidate->artwork),
            'releaseCount' => $candidate->releaseCount,
        ];
    }

    /**
     * Returns null when the data is not a stored candidate.
     */
    public function fromArray(mixed $data): ?TrackCandidate
    {
        $data = new JsonData($data);
        $source = $data->get('source')->text();
        $id = $data->get('id')->text();
        $artist = $data->get('artist')->text();
        $title = $data->get('title')->text();

        if ($source === null || $id === null || $artist === null || $title === null) {
            return null;
        }

        return new TrackCandidate(
            source: $source,
            id: $id,
            artist: $artist,
            title: $title,
            note: $data->get('note')->text(),
            album: $data->get('album')->text(),
            isOriginalAlbum: $data->get('isOriginalAlbum')->isTrue(),
            releaseGroupId: $data->get('releaseGroupId')->text(),
            duration: $data->get('duration')->number(),
            year: $this->integer($data->get('year')),
            genre: $data->get('genre')->text(),
            isrcs: array_values(array_filter(array_map(static fn(JsonData $isrc): ?string => $isrc->text(), $data->get('isrcs')->items()))),
            links: array_values(array_filter(array_map($this->link(...), $data->get('links')->items()))),
            artwork: $this->artworkFromArray($data->get('artwork')->items()),
            releaseCount: $this->integer($data->get('releaseCount')) ?? 0,
        );
    }

    /**
     * @param list<ArtworkLink> $artwork
     *
     * @return list<array<string, mixed>>
     */
    public function artworkToArray(array $artwork): array
    {
        return array_map(static fn(ArtworkLink $link): array => [
            'url' => $link->url,
            'size' => $link->size,
            'source' => $link->source,
        ], $artwork);
    }

    /**
     * @param array<mixed> $items
     *
     * @return list<ArtworkLink>
     */
    public function artworkFromArray(array $items): array
    {
        return array_values(array_filter(array_map(
            fn(mixed $item): ?ArtworkLink => $this->artwork($item instanceof JsonData ? $item : new JsonData($item)),
            $items,
        )));
    }

    private function link(JsonData $data): ?ServiceLink
    {
        $service = Service::tryFrom($data->get('service')->text() ?? '');
        $url = $data->get('url')->text();
        $source = $data->get('source')->text();

        return $service === null || $url === null || $source === null ? null : new ServiceLink($service, $url, $source);
    }

    private function artwork(JsonData $data): ?ArtworkLink
    {
        $url = $data->get('url')->text();
        $source = $data->get('source')->text();

        return $url === null || $source === null ? null : new ArtworkLink($url, $this->integer($data->get('size')), $source);
    }

    private function integer(JsonData $data): ?int
    {
        $number = $data->number();

        return $number === null ? null : (int) $number;
    }
}
