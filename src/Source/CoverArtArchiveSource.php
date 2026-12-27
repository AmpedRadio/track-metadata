<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Source;

use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use Override;

/**
 * Finds album covers in the Cover Art Archive, up to 1200 pixels wide.
 *
 * It needs no key, but it does need MusicBrainz as a source to know which album to look for. It checks that a
 * cover exists, and returns the addresses of three sizes, starting with the 500 pixel one.
 */
final readonly class CoverArtArchiveSource implements ArtworkSourceInterface
{
    private const string URL = 'https://coverartarchive.org/release-group/';

    private const array SIZES = [500, 1200, 250];

    public function __construct(
        private JsonClient $client,
    ) {}

    #[Override]
    public function name(): string
    {
        return SourceType::CoverArtArchive->value;
    }

    #[Override]
    public function artwork(string $releaseGroupId): array
    {
        $front = self::URL . rawurlencode($releaseGroupId) . '/front-';

        if (! $this->client->exists($front . self::SIZES[0])) {
            return [];
        }

        return array_map(fn(int $size): ArtworkLink => new ArtworkLink(url: $front . $size, size: $size, source: $this->name()), self::SIZES);
    }
}
