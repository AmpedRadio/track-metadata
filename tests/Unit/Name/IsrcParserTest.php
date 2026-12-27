<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Name;

use AmpedRadio\TrackMetadata\Name\IsrcParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class IsrcParserTest extends TestCase
{
    #[Test]
    #[TestWith(['USRC17607839', 'USRC17607839'])]
    #[TestWith(['us-rc1-76-07839', 'USRC17607839'])]
    #[TestWith(['ISRC: US RC1 76 07839 ', 'USRC17607839'])]
    #[TestWith(['USRC1760783', null])]
    #[TestWith(['x OR artist:y', null])]
    #[TestWith(['', null])]
    public function it_reads_valid_codes_only(string $text, ?string $code): void
    {
        self::assertSame($code, new IsrcParser()->parse($text));
    }
}
