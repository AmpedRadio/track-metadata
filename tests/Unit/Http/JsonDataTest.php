<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Http;

use AmpedRadio\TrackMetadata\Http\JsonData;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JsonDataTest extends TestCase
{
    #[Test]
    #[TestWith(['https://example.com'])]
    #[TestWith(['http://example.com:8080/a/b?c=d&e=%20#f'])]
    #[TestWith(['https://is1-ssl.mzstatic.com/image/thumb/a/100x100bb.jpg'])]
    #[TestWith(['https://example.com/björk'])]
    public function it_accepts_web_addresses(string $url): void
    {
        self::assertSame($url, new JsonData($url)->url());
    }

    #[Test]
    #[TestWith(['javascript:alert(1)'])]
    #[TestWith(['data:text/html,x'])]
    #[TestWith(['file:///etc/hosts'])]
    #[TestWith(['//example.com/a'])]
    #[TestWith(['https://someone@example.com/a'])]
    #[TestWith(['https://example.com\\@example.org/a'])]
    #[TestWith(['https://example.com/"onclick="alert(1)'])]
    #[TestWith(["https://example.com/a\nb"])]
    #[TestWith(['http://localhost/a'])]
    #[TestWith(['http://127.0.0.1/a'])]
    #[TestWith(['http://[::1]/a'])]
    #[TestWith([null])]
    public function it_refuses_addresses_that_are_not_safe(?string $url): void
    {
        self::assertNull(new JsonData($url)->url());
    }

    #[Test]
    #[TestWith([INF])]
    #[TestWith([NAN])]
    #[TestWith(['1e999'])]
    public function it_refuses_numbers_that_are_not_finite(float|string $number): void
    {
        self::assertNull(new JsonData($number)->number());
        self::assertNull(new JsonData($number)->integer());
    }

    #[Test]
    public function it_only_gives_whole_numbers_that_are_exact(): void
    {
        self::assertSame(12, new JsonData('12.9')->integer());
        self::assertNull(new JsonData(1e300)->integer());
    }
}
