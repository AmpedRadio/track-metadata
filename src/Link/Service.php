<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

use AmpedRadio\TrackMetadata\Http\WebAddress;

/**
 * The music services that a track can be linked to.
 *
 * The order of the cases is the suggested order for showing links, and lookup results use it.
 */
enum Service: string
{
    case Spotify = 'spotify';
    case AppleMusic = 'apple-music';
    case AmazonMusic = 'amazon-music';
    case YouTube = 'youtube';
    case YouTubeMusic = 'youtube-music';
    case Deezer = 'deezer';
    case Tidal = 'tidal';
    case Bandcamp = 'bandcamp';
    case SoundCloud = 'soundcloud';
    case Qobuz = 'qobuz';

    /** Every country with an Amazon store. Others can own names such as "music.amazon.example". */
    private const array AMAZON_HOSTS = [
        'music.amazon.com', 'music.amazon.ae', 'music.amazon.ca', 'music.amazon.co.jp', 'music.amazon.co.uk',
        'music.amazon.co.za', 'music.amazon.com.au', 'music.amazon.com.be', 'music.amazon.com.br', 'music.amazon.com.mx',
        'music.amazon.com.tr', 'music.amazon.de', 'music.amazon.eg', 'music.amazon.es', 'music.amazon.fr',
        'music.amazon.ie', 'music.amazon.in', 'music.amazon.it', 'music.amazon.nl', 'music.amazon.pl',
        'music.amazon.sa', 'music.amazon.se', 'music.amazon.sg',
    ];

    /**
     * Recognizes a service by the host in a link. Returns null for other sites, and for addresses that are not safe.
     */
    public static function fromUrl(string $url): ?self
    {
        if (! WebAddress::isSafe($url)) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            $host === 'open.spotify.com' => self::Spotify,
            in_array($host, ['music.apple.com', 'itunes.apple.com'], true) => self::AppleMusic,
            in_array($host, self::AMAZON_HOSTS, true) => self::AmazonMusic,
            $host === 'music.youtube.com' => self::YouTubeMusic,
            in_array($host, ['youtube.com', 'www.youtube.com', 'youtu.be'], true) => self::YouTube,
            in_array($host, ['deezer.com', 'www.deezer.com'], true) => self::Deezer,
            in_array($host, ['tidal.com', 'www.tidal.com', 'listen.tidal.com'], true) => self::Tidal,
            str_ends_with($host, '.bandcamp.com') => self::Bandcamp,
            in_array($host, ['soundcloud.com', 'www.soundcloud.com'], true) => self::SoundCloud,
            in_array($host, ['open.qobuz.com', 'www.qobuz.com', 'play.qobuz.com'], true) => self::Qobuz,
            default => null,
        };
    }
}
