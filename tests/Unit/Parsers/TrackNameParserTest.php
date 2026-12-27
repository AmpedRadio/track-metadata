<?php

declare(strict_types=1);

namespace Mavrck\MusicianProfiler\Tests\Unit\Parsers;

use Mavrck\MusicianProfiler\Data\TrackVersion;
use Mavrck\MusicianProfiler\Parsers\TrackNameParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TrackNameParserTest extends TestCase
{
    /**
     * @param list<string> $featured
     */
    #[Test]
    #[TestWith(['Beatles, The', 'The Beatles', []])]
    #[TestWith(['  The   Beatles ', 'The Beatles', []])]
    #[TestWith(['Santana feat. Rob Thomas', 'Santana', ['Rob Thomas']])]
    #[TestWith(['Santana (ft Rob Thomas)', 'Santana', ['Rob Thomas']])]
    #[TestWith(['Santana Featuring Rob Thomas', 'Santana', ['Rob Thomas']])]
    #[TestWith(['Simon & Garfunkel', 'Simon & Garfunkel', []])]
    #[TestWith(['Earth, Wind & Fire', 'Earth, Wind & Fire', []])]
    #[TestWith(['Six Ft Under', 'Six Ft Under', []])]
    #[TestWith(['Little Feat', 'Little Feat', []])]
    public function it_cleans_artists(string $text, string $name, array $featured): void
    {
        $artist = new TrackNameParser()->artist($text);

        self::assertSame($name, $artist->name);
        self::assertSame($featured, $artist->featuredArtists);
    }

    /**
     * @param list<string> $versions
     */
    #[Test]
    #[TestWith(['Bohemian Rhapsody (Remastered 2011)', 'Bohemian Rhapsody', ['remaster: Remastered 2011']])]
    #[TestWith(['Bohemian Rhapsody - 2011 Remaster', 'Bohemian Rhapsody', ['remaster: 2011 Remaster']])]
    #[TestWith(['Creep (Radio Edit)', 'Creep', ['radio-edit: Radio Edit']])]
    #[TestWith(['Hurt [Live at Glastonbury]', 'Hurt', ['live: Live at Glastonbury']])]
    #[TestWith(['Hurt - Live - Remastered', 'Hurt', ['live: Live', 'remaster: Remastered']])]
    #[TestWith(['One (Live / Remastered 2005)', 'One', ['live: Live / Remastered 2005']])]
    #[TestWith(['Blue Monday (Extended Mix)', 'Blue Monday', ['extended: Extended Mix']])]
    #[TestWith(['Time (You and I)', 'Time (You and I)', []])]
    #[TestWith(['Live and Let Die', 'Live and Let Die', []])]
    #[TestWith(['Medley (Live and Let Die)', 'Medley (Live and Let Die)', []])]
    #[TestWith(['(Live)', '(Live)', []])]
    public function it_separates_versions_from_titles(string $text, string $name, array $versions): void
    {
        $title = new TrackNameParser()->title($text);

        self::assertSame($name, $title->name);
        self::assertSame($versions, array_map(
            static fn(TrackVersion $version): string => "{$version->type->value}: {$version->label}",
            $title->versions,
        ));
    }

    #[Test]
    #[TestWith(['Smooth (ft. Rob Thomas)', 'Smooth', 0])]
    #[TestWith(['Smooth feat. Rob Thomas (Radio Edit)', 'Smooth', 1])]
    #[TestWith(['Smooth ft. Rob Thomas - Radio Edit', 'Smooth', 1])]
    public function it_separates_featured_artists_from_titles(string $text, string $name, int $versions): void
    {
        $title = new TrackNameParser()->title($text);

        self::assertSame($name, $title->name);
        self::assertSame(['Rob Thomas'], $title->featuredArtists);
        self::assertCount($versions, $title->versions);
    }

    #[Test]
    #[TestWith(['Nina Simone - Feeling Good', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['Nina Simone – Feeling Good', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['Nina Simone - Feeling Good - Live', 'Nina Simone', 'Feeling Good - Live'])]
    #[TestWith(['Jay-Z', null, 'Jay-Z'])]
    public function it_splits_combined_text(string $text, ?string $artist, string $title): void
    {
        self::assertSame(['artist' => $artist, 'title' => $title], new TrackNameParser()->split($text));
    }
}
