<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Source;

/**
 * The sources that come with this package.
 */
enum SourceType: string
{
    case Itunes = 'itunes';
    case MusicBrainz = 'musicbrainz';
}
