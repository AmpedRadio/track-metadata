<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Text;

enum FeaturedArtistPlacement
{
    case WithArtist;
    case WithTitle;
    case Hidden;
}
