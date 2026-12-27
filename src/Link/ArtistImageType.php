<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

/**
 * What an artist picture shows, and so where it fits on a page.
 */
enum ArtistImageType: string
{
    case Photo = 'photo';
    case Logo = 'logo';

    /** A wide picture that suits a page background. */
    case Background = 'background';
}
