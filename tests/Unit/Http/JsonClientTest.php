<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Http;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Tests\FakeTimer;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class JsonClientTest extends TestCase
{
    private FakeTimer $timer;

    #[Override]
    protected function setUp(): void
    {
        $this->timer = new FakeTimer();
    }

    #[Test]
    public function it_sends_the_query_and_user_agent(): void
    {
        $http = new FakeHttpClient(['example.com' => [['ok' => true]]]);

        self::assertSame(['ok' => true], $this->client($http)->get('https://example.com/find', ['q' => 'a b&c'], 0));
        self::assertSame('https://example.com/find?q=a%20b%26c', (string) $http->requests[0]->getUri());
        self::assertSame('test-app', $http->requests[0]->getHeaderLine('User-Agent'));
    }

    #[Test]
    public function it_keeps_calls_to_one_host_apart(): void
    {
        $client = $this->client(new FakeHttpClient(['one.com' => [[], []], 'two.com' => [[]]]));

        $client->get('https://one.com/', [], 3.0);
        $client->get('https://two.com/', [], 3.0);
        self::assertSame([], $this->timer->waits);

        $client->get('https://one.com/', [], 3.0);
        self::assertSame([3.0], $this->timer->waits);
    }

    #[Test]
    #[TestWith([429])]
    #[TestWith([503])]
    public function it_waits_as_long_as_a_busy_service_asks(int $status): void
    {
        $http = new FakeHttpClient(['example.com' => [new Response($status, ['Retry-After' => '4']), ['ok' => true]]]);

        self::assertSame(['ok' => true], $this->client($http)->get('https://example.com/', [], 0));
        self::assertSame([4.0], $this->timer->waits);
    }

    #[Test]
    public function it_accepts_a_date_to_retry_after(): void
    {
        $date = gmdate('D, d M Y H:i:s \G\M\T', 1_000_005);
        $http = new FakeHttpClient(['example.com' => [new Response(429, ['Retry-After' => $date]), []]]);

        $this->client($http)->get('https://example.com/', [], 0);

        self::assertSame([5.0], $this->timer->waits);
    }

    #[Test]
    public function it_waits_longer_each_time_and_then_gives_up(): void
    {
        $http = new FakeHttpClient(['example.com' => array_fill(0, 9, new Response(503))]);

        try {
            $this->client($http)->get('https://example.com/', [], 0);
            self::fail('Expected the client to give up.');
        } catch (SourceUnavailableException $exception) {
            self::assertStringContainsString('status 503', $exception->getMessage());
        }

        self::assertSame([1.0, 2.0, 4.0], $this->timer->waits);
    }

    #[Test]
    public function it_does_not_start_a_wait_that_is_too_long(): void
    {
        $http = new FakeHttpClient(['example.com' => [new Response(429, ['Retry-After' => '3600'])]]);

        try {
            $this->client($http)->get('https://example.com/', [], 0);
            self::fail('Expected the client to give up.');
        } catch (SourceUnavailableException) {
            self::assertSame([], $this->timer->waits);
        }
    }

    #[Test]
    public function it_returns_null_when_an_item_does_not_exist(): void
    {
        self::assertNull($this->client(new FakeHttpClient(['example.com' => [new Response(404)]]))->get('https://example.com/', [], 0));
    }

    #[Test]
    public function it_checks_whether_something_exists_without_following_redirects(): void
    {
        $http = new FakeHttpClient(['example.com' => [new Response(307, ['Location' => 'https://other.test/']), new Response(404)]]);
        $client = $this->client($http);

        self::assertSame([true, false], [$client->exists('https://example.com/a'), $client->exists('https://example.com/b')]);
        self::assertCount(2, $http->requests);
    }

    #[Test]
    public function it_reports_other_failures_without_retrying(): void
    {
        $failures = [
            new Response(403),
            new Response(200, [], 'not json'),
            new ConnectException('No route', new Request('GET', 'https://example.com/')),
        ];

        foreach ($failures as $failure) {
            $http = new FakeHttpClient(['example.com' => [$failure]]);

            try {
                $this->client($http)->get('https://example.com/', [], 0);
                self::fail('Expected a failure.');
            } catch (SourceUnavailableException) {
                self::assertCount(1, $http->requests);
            }
        }
    }

    private function client(FakeHttpClient $http): JsonClient
    {
        return new JsonClient($http, 'test-app', 10.0, $this->timer);
    }
}
