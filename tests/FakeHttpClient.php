<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests;

use GuzzleHttp\Psr7\Response;
use Override;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Answers with prepared responses, so that tests never use the network.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * @param array<string, list<array<mixed>|ResponseInterface|ClientExceptionInterface>> $responses Answers in order, by part of the URL.
     */
    public function __construct(
        private array $responses,
    ) {}

    #[Override]
    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;

        foreach ($this->responses as $part => $answers) {
            if ($answers === [] || ! str_contains((string) $request->getUri(), $part)) {
                continue;
            }

            $answer = $answers[0];
            $this->responses[$part] = array_slice($answers, 1);

            if ($answer instanceof ClientExceptionInterface) {
                throw $answer;
            }

            return is_array($answer) ? new Response(200, [], json_encode($answer, JSON_THROW_ON_ERROR)) : $answer;
        }

        throw new RuntimeException("Unexpected request: {$request->getUri()}");
    }

    /**
     * @return list<string>
     */
    public function urls(): array
    {
        return array_map(static fn(RequestInterface $request): string => rawurldecode((string) $request->getUri()), $this->requests);
    }
}
