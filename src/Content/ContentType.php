<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Content;

enum ContentType: string
{
    case Song = 'song';
    case NotSong = 'not-song';
    case Unknown = 'unknown';
}
