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
            'duration' => $candidate->duration,
            'year' => $candidate->year,
            'genre' => $candidate->genre,
            'isrcs' => $candidate->isrcs,
            'links' => array_map(static fn(ServiceLink $link): array => [
                'service' => $link->service->value,
                'url' => $link->url,
                'source' => $link->source,
            ], $candidate->links),
            'artwork' => array_map(static fn(ArtworkLink $artwork): array => [
                'url' => $artwork->url,
                'size' => $artwork->size,
                'source' => $artwork->source,
            ], $candidate->artwork),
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
            duration: $data->get('duration')->number(),
            year: $this->integer($data->get('year')),
            genre: $data->get('genre')->text(),
            isrcs: array_values(array_filter(array_map(static fn(JsonData $isrc): ?string => $isrc->text(), $data->get('isrcs')->items()))),
            links: array_values(array_filter(array_map($this->link(...), $data->get('links')->items()))),
            artwork: array_values(array_filter(array_map($this->artwork(...), $data->get('artwork')->items()))),
            releaseCount: $this->integer($data->get('releaseCount')) ?? 0,
        );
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
