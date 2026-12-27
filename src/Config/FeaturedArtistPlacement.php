<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Config;

/**
 * Where featured artists appear in the display values.
 *
 * This only changes `displayArtist` and `displayTitle`. The separate `featuredArtists` list is always filled in.
 */
enum FeaturedArtistPlacement
{
    /** "Santana feat. Rob Thomas" and "Smooth". */
    case WithArtist;

    /** "Santana" and "Smooth feat. Rob Thomas". */
    case WithTitle;

    /** "Santana" and "Smooth". */
    case Hidden;
}
