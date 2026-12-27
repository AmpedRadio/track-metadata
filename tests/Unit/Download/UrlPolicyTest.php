<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Download;

use AmpedRadio\TrackMetadata\Download\UrlPolicy;
use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class UrlPolicyTest extends TestCase
{
    private const array HOSTS = ['cdn.example.com', '*.station.example', 'localhost:8000', '[::1]:8000'];

    #[Test]
    #[TestWith(['https://cdn.example.com/a.mp3'])]
    #[TestWith(['http://CDN.example.com:80/a.mp3?token=1'])]
    #[TestWith(['https://a.station.example/a.mp3'])]
    #[TestWith(['https://a.b.station.example/a.mp3'])]
    #[TestWith(['http://localhost:8000/a.mp3'])]
    #[TestWith(['http://[::1]:8000/a.mp3'])]
    public function it_allows_listed_hosts(string $url): void
    {
        self::assertSame('/a.mp3', new UrlPolicy(self::HOSTS)->check($url)->getPath());
    }

    #[Test]
    #[TestWith(['https://example.com/a.mp3'])]
    #[TestWith(['https://cdn.example.com.evil.test/a.mp3'])]
    #[TestWith(['https://evilcdn.example.com/a.mp3'])]
    #[TestWith(['https://station.example/a.mp3'])]
    #[TestWith(['https://evilstation.example/a.mp3'])]
    #[TestWith(['https://cdn.example.com:8443/a.mp3'])]
    #[TestWith(['https://cdn.example.com./a.mp3'])]
    #[TestWith(['http://localhost/a.mp3'])]
    #[TestWith(['http://127.0.0.1:8000/a.mp3'])]
    #[TestWith(['http://2130706433:8000/a.mp3'])]
    #[TestWith(['http://169.254.169.254/latest/meta-data'])]
    #[TestWith(['https://cdn.example.com@evil.test/a.mp3'])]
    #[TestWith(['http://a%2F.station.example/a.mp3'])]
    #[TestWith(['http://a%00.station.example/a.mp3'])]
    #[TestWith(['https://user:pass@cdn.example.com/a.mp3'])]
    #[TestWith(['https://evil.test\@cdn.example.com/a.mp3'])]
    #[TestWith(['https://evil.test#@cdn.example.com/a.mp3'])]
    #[TestWith(["https://cdn.example.com/a.mp3\r\nHost: evil.test"])]
    #[TestWith(['ftp://cdn.example.com/a.mp3'])]
    #[TestWith(['file:///etc/passwd'])]
    #[TestWith(['//cdn.example.com/a.mp3'])]
    #[TestWith(['/etc/passwd'])]
    #[TestWith([''])]
    public function it_refuses_everything_else(string $url): void
    {
        $this->expectException(UrlNotAllowedException::class);

        new UrlPolicy(self::HOSTS)->check($url);
    }

    #[Test]
    public function it_allows_nothing_by_default(): void
    {
        $this->expectException(UrlNotAllowedException::class);

        new UrlPolicy([])->check('http://localhost/a.mp3');
    }
}
