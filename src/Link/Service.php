<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Link;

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

    /**
     * Recognizes a service by the host in a link. Returns null for other sites, and for anything but http and https.
     */
    public static function fromUrl(string $url): ?self
    {
        // Anything else, such as "javascript:", would be unsafe to show as a link.
        if (preg_match('#^https?://#i', $url) !== 1) {
            return null;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            $host === 'open.spotify.com' => self::Spotify,
            in_array($host, ['music.apple.com', 'itunes.apple.com'], true) => self::AppleMusic,
            preg_match('/^music\.amazon\.[a-z.]+$/', $host) === 1 => self::AmazonMusic,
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
