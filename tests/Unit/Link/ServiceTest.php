<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Link;

use AmpedRadio\TrackMetadata\Link\Service;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ServiceTest extends TestCase
{
    #[Test]
    #[TestWith(['https://open.spotify.com/track/1', Service::Spotify])]
    #[TestWith(['https://music.apple.com/us/album/1', Service::AppleMusic])]
    #[TestWith(['https://music.amazon.co.uk/albums/1', Service::AmazonMusic])]
    #[TestWith(['https://music.youtube.com/watch?v=1', Service::YouTubeMusic])]
    #[TestWith(['https://www.youtube.com/watch?v=1', Service::YouTube])]
    #[TestWith(['https://someband.bandcamp.com/track/1', Service::Bandcamp])]
    #[TestWith(['https://www.offiziellecharts.de/1', null])]
    #[TestWith(['https://open.spotify.com.example.com/track/1', null])]
    #[TestWith(['https://music.amazon.example/albums/1', null])]
    #[TestWith(['not a url', null])]
    public function it_recognises_services(string $url, ?Service $expected): void
    {
        self::assertSame($expected, Service::fromUrl($url));
    }

    #[Test]
    #[TestWith(['javascript://open.spotify.com/%0aalert(1)'])]
    #[TestWith(['//open.spotify.com/track/1'])]
    #[TestWith(['https://example.com\\@open.spotify.com/track/1'])]
    #[TestWith(['https://someone@open.spotify.com/track/1'])]
    public function it_only_accepts_web_addresses(string $url): void
    {
        self::assertNull(Service::fromUrl($url));
    }

}
