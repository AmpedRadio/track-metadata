<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\ArtistImage;
use AmpedRadio\TrackMetadata\Link\ArtistImageType;
use Override;
use SensitiveParameter;

/**
 * Finds photos, logos and backgrounds of artists in TheAudioDB.
 *
 * It is added when `theAudioDbKey` is set, and needs MusicBrainz as a source to know who the artist is. The key
 * is part of the address of every request, so it is kept out of error messages.
 */
final readonly class TheAudioDbSource implements ArtistImageSourceInterface
{
    private const string URL = 'https://www.theaudiodb.com/api/v1/json/';

    /** The free plan allows 30 calls a minute. */
    private const float INTERVAL = 2.0;

    private const array IMAGES = [
        'strArtistThumb' => ArtistImageType::Photo,
        'strArtistLogo' => ArtistImageType::Logo,
        'strArtistFanart' => ArtistImageType::Background,
        'strArtistFanart2' => ArtistImageType::Background,
        'strArtistFanart3' => ArtistImageType::Background,
        'strArtistFanart4' => ArtistImageType::Background,
    ];

    public function __construct(
        private JsonClient $client,
        #[SensitiveParameter]
        private string $key,
    ) {}

    #[Override]
    public function name(): string
    {
        return 'theaudiodb';
    }

    #[Override]
    public function artistImages(string $artistId): array
    {
        $key = rawurlencode($this->key);
        $data = $this->client->get(self::URL . "{$key}/artist-mb.php", query: ['i' => $artistId], interval: self::INTERVAL, secret: $this->key);

        // An unknown artist gives an empty answer. Only a key it does not know gives "not found".
        if ($data === null) {
            throw new SourceUnavailableException('TheAudioDB did not accept the key.');
        }

        $artist = new JsonData($data)->get('artists', 0);
        $images = [];

        foreach (self::IMAGES as $field => $type) {
            $url = $artist->get($field)->url();

            if ($url !== null) {
                $images[] = new ArtistImage(type: $type, url: $url, source: $this->name());
            }
        }

        return $images;
    }
}
