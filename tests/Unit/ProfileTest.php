<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Tests\Unit;

use InvalidArgumentException;
use Mavrck\MusicianProfiler\Profile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Profile::class)]
final class ProfileTest extends TestCase
{
    #[Test]
    public function it_holds_the_musician_name(): void
    {
        self::assertSame('Nina Simone', new Profile('Nina Simone')->name);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['   '])]
    public function it_rejects_a_blank_name(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('A musician profile requires a name.');

        new Profile($name);
    }
}
