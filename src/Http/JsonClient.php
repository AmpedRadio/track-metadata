<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Http;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Request;
use JsonException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use SensitiveParameter;
use Throwable;

/**
 * Fetches JSON while keeping to each service's pace, and waits when a service asks for it.
 *
 * - Calls to the same host are spaced out, because services block clients that ask too often.
 * - A busy service is tried again after a growing delay, or after the time it asks for in `Retry-After`.
 *   When the waits would add up to more than the limit, it gives up.
 * - Every failure becomes a SourceUnavailableException, so sources do not have to handle HTTP errors.
 *
 * The pace is kept per instance. Several PHP processes at once can still go over a service's limit.
 */
final class JsonClient
{
    private const array RETRYABLE = [429, 502, 503, 504];

    /** @var array<string, float> When each host was last called. */
    private array $lastCalls = [];

    public function __construct(
        private readonly ClientInterface $client,
        private readonly string $userAgent,
        private readonly float $maxWait,
        private readonly TimerInterface $timer = new SystemTimer(),
    ) {}

    /**
     * @param array<string, string|int> $query
     * @param float $interval The fewest seconds allowed between two calls to the same host.
     * @param string|null $secret Part of the URL to keep out of error messages, such as a key. Give it as it is, not encoded.
     *
     * @return array<mixed>|null Null when the service has no such item.
     *
     * @throws SourceUnavailableException
     */
    public function get(#[SensitiveParameter] string $url, array $query, float $interval, #[SensitiveParameter] ?string $secret = null): ?array
    {
        $response = $this->send(
            request: new Request('GET', $url . '?' . http_build_query($query, encoding_type: PHP_QUERY_RFC3986)),
            interval: $interval,
            secret: $secret,
        );

        return $response === null ? null : $this->decode($response, (string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * Sends a file together with form fields.
     *
     * @param array<string, string> $fields
     * @param string $content The content of the file.
     * @param string|null $secret Part of the request to keep out of error messages, such as a key.
     *
     * @return array<mixed>|null Null when the service has no such item.
     *
     * @throws SourceUnavailableException
     */
    public function postFile(
        string $url,
        #[SensitiveParameter]
        array $fields,
        string $filename,
        string $content,
        float $interval = 0.0,
        #[SensitiveParameter]
        ?string $secret = null,
    ): ?array {
        $parts = array_map(
            static fn(string $name, string $value): array => ['name' => $name, 'contents' => $value],
            array_keys($fields),
            array_values($fields),
        );
        $body = new MultipartStream([...$parts, ['name' => 'file', 'contents' => $content, 'filename' => $filename]]);
        $response = $this->send(
            request: new Request('POST', $url, ['Content-Type' => "multipart/form-data; boundary={$body->getBoundary()}"], $body),
            interval: $interval,
            secret: $secret,
        );

        return $response === null ? null : $this->decode($response, (string) parse_url($url, PHP_URL_HOST));
    }

    /**
     * Whether a URL leads to something. A redirect counts, and is not followed.
     *
     * @throws SourceUnavailableException
     */
    public function exists(string $url, float $interval = 0.0): bool
    {
        return $this->send(new Request('GET', $url), $interval, accepted: [200, 301, 302, 303, 307, 308]) !== null;
    }

    /**
     * @param list<int> $accepted The statuses that count as an answer.
     *
     * @return ResponseInterface|null Null when the service has no such item.
     */
    private function send(
        #[SensitiveParameter]
        RequestInterface $request,
        float $interval,
        array $accepted = [200],
        #[SensitiveParameter]
        ?string $secret = null,
    ): ?ResponseInterface {
        $request = $request->withHeader('Accept', 'application/json')->withHeader('User-Agent', $this->userAgent);
        $host = $request->getUri()->getHost();
        $waited = 0.0;

        for ($attempt = 0; ; $attempt++) {
            $this->keepPace($host, $interval);

            try {
                // A second try has to send the body from the start again.
                $request->getBody()->rewind();
                $response = $this->client->sendRequest($request);
                $status = $response->getStatusCode();
                $problem = "{$host} answered with status {$status}";
            } catch (Throwable $exception) {
                if ($secret !== null && $secret !== '') {
                    // The original exception holds the URL, so it is left out as well.
                    throw new SourceUnavailableException("{$host} could not be reached: {$this->without($secret, $exception->getMessage())}");
                }

                if (! $exception instanceof ClientExceptionInterface) {
                    throw $exception;
                }

                throw new SourceUnavailableException("{$host} could not be reached: {$exception->getMessage()}", previous: $exception);
            }

            if ($status === 404) {
                return null;
            }

            if (in_array($status, $accepted, true)) {
                return $response;
            }

            if (! in_array($status, self::RETRYABLE, true)) {
                throw new SourceUnavailableException($problem);
            }

            $delay = max($this->retryAfter($response) ?? 0.0, min(2.0 ** $attempt, 8.0));

            if ($waited + $delay > $this->maxWait) {
                throw new SourceUnavailableException("{$problem}, and waiting longer would pass the limit of {$this->maxWait} seconds");
            }

            $this->timer->wait($delay);
            $waited += $delay;
        }
    }

    /**
     * Messages can hold the URL as it was sent, or decoded.
     */
    private function without(#[SensitiveParameter] string $secret, string $message): string
    {
        return str_ireplace([rawurlencode($secret), urlencode($secret), $secret, urldecode($secret)], '***', $message);
    }

    private function keepPace(string $host, float $interval): void
    {
        $remaining = ($this->lastCalls[$host] ?? 0.0) + $interval - $this->timer->now();

        if ($remaining > 0) {
            $this->timer->wait($remaining);
        }

        $this->lastCalls[$host] = $this->timer->now();
    }

    private function retryAfter(ResponseInterface $response): ?float
    {
        $value = $response->getHeaderLine('Retry-After');

        if (is_numeric($value)) {
            return max(0.0, (float) $value);
        }

        $time = strtotime($value);

        return $time === false ? null : max(0.0, $time - $this->timer->now());
    }

    /**
     * @return array<mixed>
     */
    private function decode(ResponseInterface $response, string $host): array
    {
        try {
            $data = json_decode((string) $response->getBody(), associative: true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new SourceUnavailableException("{$host} returned invalid JSON", previous: $exception);
        }

        return is_array($data) ? $data : throw new SourceUnavailableException("{$host} returned unexpected JSON");
    }
}
