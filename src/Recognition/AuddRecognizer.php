<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Recognition;

use AmpedRadio\TrackMetadata\Audio\AudioClipReader;
use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Http\JsonClient;
use AmpedRadio\TrackMetadata\Http\JsonData;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use Override;
use SensitiveParameter;

/**
 * Identifies songs with AudD, a paid service that needs a token.
 *
 * It sends 15 seconds of sound where the file can be cut, and never the file's name. AudD listens to about 12
 * seconds, so it can find another edit of the same song. The services it links to can even describe another
 * version than the one it names, so their links and ISRC are only used when their title is the same.
 */
final readonly class AuddRecognizer implements RecognizerInterface
{
    private const string URL = 'https://api.audd.io/';

    private const float SECONDS = 15.0;

    /** AudD accepts 10 MB, and the rest of the request needs some room. */
    private const int LARGEST_CLIP = 9_500_000;

    private const int ARTWORK_SIZE = 600;

    public function __construct(
        private JsonClient $client,
        #[SensitiveParameter]
        private string $token,
        private AudioClipReader $clips = new AudioClipReader(),
        private TrackNameParser $names = new TrackNameParser(),
        private MatchScorer $scorer = new MatchScorer(),
    ) {}

    #[Override]
    public function name(): string
    {
        return 'audd';
    }

    #[Override]
    public function recognize(string $path, AudioFile $file, string $country): ?TrackCandidate
    {
        $clip = $this->clips->read($path, $file, self::SECONDS, self::LARGEST_CLIP)
            ?? throw new SourceUnavailableException('The file is too large for AudD, and this format cannot be cut.');

        $answer = new JsonData($this->client->postFile(
            url: self::URL,
            fields: ['api_token' => $this->token, 'return' => 'apple_music,spotify,deezer', 'market' => strtolower($country)],
            filename: $clip->filename,
            content: $clip->content,
            secret: $this->token,
        ));

        if ($answer->get('status')->text() !== 'success') {
            $code = $answer->get('error', 'error_code')->text() ?? 'unknown';
            $message = str_replace($this->token, '***', $answer->get('error', 'error_message')->text() ?? 'no explanation');

            throw new SourceUnavailableException("AudD gave error {$code}: {$message}");
        }

        return $this->candidate($answer->get('result'));
    }

    private function candidate(JsonData $song): ?TrackCandidate
    {
        $artist = $song->get('artist')->text();
        $title = $song->get('title')->text();

        if ($artist === null || $title === null) {
            return null;
        }

        [$apple, $spotify, $deezer] = [$song->get('apple_music'), $song->get('spotify'), $song->get('deezer')];
        $appleTitle = $this->titleOf($title, $apple->get('name'));
        $spotifyTitle = $this->titleOf($title, $spotify->get('name'));
        $deezerTitle = $this->titleOf($title, $deezer->get('title'));
        // Entries for another version are treated as if they were not there.
        $apple = $appleTitle === null ? new JsonData(null) : $apple;
        $spotify = $spotifyTitle === null ? new JsonData(null) : $spotify;
        $deezer = $deezerTitle === null ? new JsonData(null) : $deezer;
        $milliseconds = $apple->get('durationInMillis')->number() ?? $spotify->get('duration_ms')->number();

        return new TrackCandidate(
            source: $this->name(),
            // AudD has no ID of its own for a song, only a page about it.
            id: $song->get('song_link')->url() ?? "{$artist} - {$title}",
            artist: $artist,
            title: $title,
            note: $this->versionNote($title, $appleTitle ?? $spotifyTitle ?? $deezerTitle),
            album: $song->get('album')->text(),
            duration: $milliseconds === null ? $deezer->get('duration')->number() : $milliseconds / 1000,
            genre: $apple->get('genreNames', 0)->text(),
            isrcs: $this->isrcs($apple->get('isrc'), $spotify->get('external_ids', 'isrc'), $deezer->get('isrc')),
            links: $this->links($spotify->get('external_urls', 'spotify')->url(), $apple->get('url')->url(), $deezer->get('link')->url()),
            artwork: $this->artwork($apple->get('artwork', 'url')->text()),
        );
    }

    /**
     * A service's title for the song, or null when it is about another song or an unknown version.
     */
    private function titleOf(string $title, JsonData $found): ?string
    {
        $found = $found->text();

        return $found !== null && $this->scorer->areSameName($this->names->title($title)->name, $this->names->title($found)->name) ? $found : null;
    }

    /**
     * AudD often leaves out that a recording is live or remixed, when the services do mention it.
     */
    private function versionNote(string $title, ?string $serviceTitle): ?string
    {
        return $serviceTitle === null || $this->names->title($title)->versions !== []
            ? null
            : array_first($this->names->title($serviceTitle)->versions)?->label;
    }

    /**
     * @return list<string>
     */
    private function isrcs(JsonData ...$codes): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn(JsonData $code): ?string => $code->text(), array_values($codes)),
            static fn(?string $code): bool => $code !== null,
        )));
    }

    /**
     * @return list<ServiceLink>
     */
    private function links(?string ...$urls): array
    {
        $links = [];

        foreach ($urls as $url) {
            $service = $url === null ? null : Service::fromUrl($url);

            if ($url !== null && $service !== null) {
                $links[] = new ServiceLink(service: $service, url: $this->withoutTracking($url), source: $this->name());
            }
        }

        return $links;
    }

    /**
     * Apple Music links come with codes that say who sent the visitor.
     */
    private function withoutTracking(string $url): string
    {
        [$page, $query] = [...explode('?', $url, 2), ''];
        $kept = array_filter(
            explode('&', $query),
            static fn(string $part): bool => $part !== '' && ! in_array(explode('=', $part)[0], ['app', 'at', 'ct', 'uo'], true),
        );

        return $kept === [] ? $page : $page . '?' . implode('&', $kept);
    }

    /**
     * @return list<ArtworkLink>
     */
    private function artwork(?string $template): array
    {
        $size = self::ARTWORK_SIZE;
        $url = new JsonData(str_replace(['{w}', '{h}'], (string) $size, $template ?? ''))->url();

        return $url === null ? [] : [new ArtworkLink(url: $url, size: $size, source: $this->name())];
    }
}
