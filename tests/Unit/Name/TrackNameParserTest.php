<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Name;

use AmpedRadio\TrackMetadata\Name\ArtistTitle;
use AmpedRadio\TrackMetadata\Name\TrackNameParser;
use AmpedRadio\TrackMetadata\Name\TrackVersion;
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
    #[TestWith(['B Squared f/Eli Boyer', 'B Squared', ['Eli Boyer']])]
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
    #[TestWith(['Hurt – Live — Remastered', 'Hurt', ['live: Live', 'remaster: Remastered']])]
    #[TestWith(['Hurt - Live - Remastered', 'Hurt', ['live: Live', 'remaster: Remastered']])]
    #[TestWith(['One (Live / Remastered 2005)', 'One', ['live: Live / Remastered 2005']])]
    #[TestWith(['Blue Monday (Extended Mix)', 'Blue Monday', ['extended: Extended Mix']])]
    #[TestWith(["Nothin' But A Good Time (88)", "Nothin' But A Good Time", []])]
    #[TestWith(['Makings of Tomorrow (from the Netflix Film "14TH")', 'Makings of Tomorrow', []])]
    #[TestWith(['Let It Go [From "Frozen"]', 'Let It Go', []])]
    #[TestWith(['Song (88) (Live)', 'Song', ['live: Live']])]
    #[TestWith(['The Time Machine (1960)', 'The Time Machine (1960)', []])]
    #[TestWith(['Letter (From a Friend)', 'Letter (From a Friend)', []])]
    #[TestWith(['(88)', '(88)', []])]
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
    #[TestWith(['Smooth ft. Rob Thomas – Radio Edit', 'Smooth', 1])]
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
        self::assertEquals(new ArtistTitle(artist: $artist, title: $title), new TrackNameParser()->split($text));
    }

    #[Test]
    #[TestWith(['Santana - Smooth', 'Santana', 'Smooth'])]
    #[TestWith(['Santana - Smooth (Remix)', 'Santana', 'Smooth (Remix)'])]
    #[TestWith(['Santana - Smooth - Remix', 'Santana', 'Smooth - Remix'])]
    #[TestWith(['Santana – Smooth – Live', 'Santana', 'Smooth – Live'])]
    #[TestWith(['Mike + The Mechanics - All I Need Is a Miracle (2014 Remastered)', 'Mike + The Mechanics', 'All I Need Is a Miracle (2014 Remastered)'])]
    #[TestWith(['Rihanna - Only Girl (In The World) - Martial Simon Remix', 'Rihanna', 'Only Girl (In The World) - Martial Simon Remix'])]
    #[TestWith(['India.Arie - Acoustic Soul', 'India.Arie', 'Acoustic Soul'])]
    #[TestWith(['Wings - Live and Let Die', 'Wings', 'Live and Let Die'])]
    #[TestWith(['Smooth - Live', null, 'Smooth - Live'])]
    #[TestWith(['Smooth – Live', null, 'Smooth – Live'])]
    #[TestWith(['Smooth - 2011 Remaster', null, 'Smooth - 2011 Remaster'])]
    #[TestWith(['Smooth - Remastered 2011', null, 'Smooth - Remastered 2011'])]
    #[TestWith(['Smooth - Live at Wembley', null, 'Smooth - Live at Wembley'])]
    #[TestWith(['Smooth - Live (2011 Remaster)', null, 'Smooth - Live (2011 Remaster)'])]
    #[TestWith(['Smooth - Live - 2011 Remaster', null, 'Smooth - Live - 2011 Remaster'])]
    #[TestWith(['Smooth', null, 'Smooth'])]
    #[TestWith(['', null, ''])]
    public function it_finds_the_artist_in_a_title(string $text, ?string $artist, string $title): void
    {
        self::assertEquals(new ArtistTitle(artist: $artist, title: $title), new TrackNameParser()->splitTitle($text));
    }

    #[Test]
    #[TestWith(['So Wicked f/Eli Boyer', 'So Wicked', 'Eli Boyer'])]
    #[TestWith(['About You (w/D.Grohl & P.Smear)', 'About You', 'D.Grohl & P.Smear'])]
    public function it_reads_the_short_forms_stations_use_for_featured_artists(string $text, string $name, string $featured): void
    {
        $title = new TrackNameParser()->title($text);

        self::assertSame($name, $title->name);
        self::assertSame([$featured], $title->featuredArtists);
    }

    #[Test]
    #[TestWith([' - live'])]
    #[TestWith([' (live)'])]
    #[TestWith([' feat. x'])]
    public function it_does_not_split_text_that_is_too_long_for_a_name(string $part): void
    {
        $text = 'Song' . str_repeat($part, 100_000);
        $start = microtime(true);

        self::assertSame($text, new TrackNameParser()->title($text)->name);
        self::assertSame($text, new TrackNameParser()->artist($text)->name);
        self::assertLessThan(1.0, microtime(true) - $start);
    }
}
