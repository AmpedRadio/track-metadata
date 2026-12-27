<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Download;

use AmpedRadio\TrackMetadata\Exception\UrlNotAllowedException;
use Uri\InvalidUriException;
use Uri\Rfc3986\Uri;

/**
 * Decides which URLs may be fetched. Nothing is allowed unless its host is listed.
 */
final readonly class UrlPolicy
{
    private const array DEFAULT_PORTS = ['http' => 80, 'https' => 443];

    /**
     * @param list<string> $allowedHosts Such as "cdn.example.com", "*.example.com" or "localhost:8000".
     */
    public function __construct(
        private array $allowedHosts,
    ) {}

    /**
     * @param Uri|null $from The URL that redirected here.
     *
     * @throws UrlNotAllowedException
     */
    public function check(string $url, ?Uri $from = null): Uri
    {
        try {
            $uri = $from === null ? new Uri($url) : $from->resolve($url);
        } catch (InvalidUriException $exception) {
            throw new UrlNotAllowedException('The URL is not valid. Spaces and special characters must be encoded.', previous: $exception);
        }

        $scheme = $uri->getScheme();
        $host = $uri->getHost();

        if ($scheme === null || ! isset(self::DEFAULT_PORTS[$scheme])) {
            throw new UrlNotAllowedException('Only http and https URLs can be fetched.');
        }

        if ($from?->getScheme() === 'https' && $scheme !== 'https') {
            throw new UrlNotAllowedException('A secure URL may not redirect to an insecure one.');
        }

        if ($uri->getUserInfo() !== null) {
            throw new UrlNotAllowedException('URLs with a username or password are not allowed.');
        }

        if ($host === null || $host === '' || ! $this->isAllowed($host, $uri->getPort(), self::DEFAULT_PORTS[$scheme])) {
            throw new UrlNotAllowedException("The host \"{$host}\" is not in the list of allowed hosts, or uses a port that is not.");
        }

        return $uri;
    }

    private function isAllowed(string $host, ?int $port, int $defaultPort): bool
    {
        $host = strtolower($host);
        $isDefaultPort = $port === null || $port === $defaultPort;

        foreach ($this->allowedHosts as $allowed) {
            $allowed = strtolower($allowed);
            $target = $host;

            if (preg_match('/:\d+$/', $allowed) === 1 && ! str_ends_with($allowed, ']')) {
                $target .= ':' . ($port ?? $defaultPort);
            } elseif (! $isDefaultPort) {
                continue;
            }

            if ($target === $allowed || (str_starts_with($allowed, '*.') && str_ends_with($target, substr($allowed, 1)))) {
                return true;
            }
        }

        return false;
    }
}
