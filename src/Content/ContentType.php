<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Content;

enum ContentType: string
{
    case Song = 'song';
    case NotSong = 'not-song';
    case Unknown = 'unknown';
}
