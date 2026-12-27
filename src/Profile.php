<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler;

use InvalidArgumentException;

final readonly class Profile
{
    public function __construct(
        public string $name,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A musician profile requires a name.');
        }
    }
}
