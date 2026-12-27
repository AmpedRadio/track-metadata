<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Config;

use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Exception\TrackMetadataExceptionInterface;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ProfilerConfigTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): ProfilerConfig}>
     */
    public static function mistakes(): iterable
    {
        yield 'confidence as a percentage' => [static fn(): ProfilerConfig => new ProfilerConfig(minimumConfidence: 80)];
        yield 'negative wait' => [static fn(): ProfilerConfig => new ProfilerConfig(maxWait: -1)];
        yield 'no cache lifetime' => [static fn(): ProfilerConfig => new ProfilerConfig(cacheTtl: 0)];
        yield 'no file size' => [static fn(): ProfilerConfig => new ProfilerConfig(maxFileSize: 0)];
        yield 'no download time' => [static fn(): ProfilerConfig => new ProfilerConfig(maxDownloadTime: 0)];
        yield 'country name' => [static fn(): ProfilerConfig => new ProfilerConfig(country: 'USA')];
    }

    /**
     * @param Closure(): ProfilerConfig $create
     */
    #[Test]
    #[DataProvider('mistakes')]
    public function it_refuses_settings_that_make_no_sense(Closure $create): void
    {
        $this->expectException(TrackMetadataExceptionInterface::class);

        $create();
    }

    #[Test]
    public function it_accepts_the_limits_and_a_lowercase_country(): void
    {
        $config = new ProfilerConfig(country: 'gb', minimumConfidence: 1.0, maxWait: 0.0);

        self::assertSame('GB', $config->country);
    }
}
