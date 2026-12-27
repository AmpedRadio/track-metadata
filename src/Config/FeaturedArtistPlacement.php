<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Config;

enum FeaturedArtistPlacement
{
    case WithArtist;
    case WithTitle;
    case Hidden;
}
