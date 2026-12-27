<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Download;

use AmpedRadio\TrackMetadata\Exception\DownloadFailedException;
use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Override;
use Psr\Http\Message\StreamInterface;

/**
 * Stops a download as soon as it is too large, whatever size the server claimed.
 */
final class SizeLimitedStream implements StreamInterface
{
    use StreamDecoratorTrait;

    private int $written = 0;

    public function __construct(
        private StreamInterface $stream,
        private readonly int $limit,
    ) {}

    #[Override]
    public function write(string $string): int
    {
        $this->written += strlen($string);

        if ($this->written > $this->limit) {
            throw new DownloadFailedException("The file is larger than the limit of {$this->limit} bytes.");
        }

        return $this->stream->write($string);
    }
}
