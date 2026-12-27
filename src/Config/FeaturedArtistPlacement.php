<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Config;

enum FeaturedArtistPlacement
{
    case WithArtist;
    case WithTitle;
    case Hidden;
}
