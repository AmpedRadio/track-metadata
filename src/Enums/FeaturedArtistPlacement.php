<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Enums;

enum FeaturedArtistPlacement
{
    case WithArtist;
    case WithTitle;
    case Hidden;
}
