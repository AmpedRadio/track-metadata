<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Link;

enum ArtistImageType: string
{
    case Photo = 'photo';
    case Logo = 'logo';

    /** A wide picture that suits a page background. */
    case Background = 'background';
}
