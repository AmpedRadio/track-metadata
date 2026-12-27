<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;

final readonly class CoverArtArchiveSource implements ArtworkSourceInterface
{
    private const string URL = 'https://coverartarchive.org/release-group/';

    private const array SIZES = [500, 1200, 250];

    public function __construct(
        private JsonClient $client,
    ) {}

    public function name(): string
    {
        return SourceType::CoverArtArchive->value;
    }

    public function artwork(string $releaseGroupId): array
    {
        $front = self::URL . rawurlencode($releaseGroupId) . '/front-';

        if (! $this->client->exists($front . self::SIZES[0])) {
            return [];
        }

        return array_map(fn(int $size): ArtworkLink => new ArtworkLink($front . $size, $size, $this->name()), self::SIZES);
    }
}
