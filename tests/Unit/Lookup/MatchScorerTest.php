<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Lookup;

use AmpedRadio\TrackMetadata\Lookup\MatchScorer;
use AmpedRadio\TrackMetadata\Name\VersionType;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MatchScorerTest extends TestCase
{
    #[Test]
    #[TestWith(['The Beatles', 'Hey Jude', 'Beatles', 'Hey Jude (Remastered 2015)'])]
    #[TestWith(['Beyonce', 'Deja Vu', 'Beyoncé', 'Déjà Vu'])]
    #[TestWith(['Simon and Garfunkel', 'Mrs Robinson', 'Simon & Garfunkel', 'Mrs. Robinson'])]
    #[TestWith(['Santana', 'Smooth', 'Santana', 'Smooth (feat. Rob Thomas)'])]
    #[TestWith(['Ed Sheeran', '÷', 'Ed Sheeran', '÷'])]
    public function it_sees_through_spelling_differences(string $artist, string $title, string $foundArtist, string $foundTitle): void
    {
        self::assertSame(1.0, $this->score(new TrackQuery($artist, $title), $foundArtist, $foundTitle));
    }

    #[Test]
    #[TestWith(['Karaoke Stars', 'Hey Jude', null])]
    #[TestWith(['The Beatles', 'Let It Be', null])]
    #[TestWith(['The Beatles', 'Hey Jude (Live)', null])]
    #[TestWith(['The Beatles', 'Hey Jude (Instrumental)', null])]
    #[TestWith(['The Beatles', 'Hey Jude', 'live, 1968-09-04: Twickenham'])]
    public function it_puts_wrong_tracks_and_versions_below_the_default_limit(string $artist, string $title, ?string $note): void
    {
        self::assertLessThan(0.8, $this->score(new TrackQuery('The Beatles', 'Hey Jude'), $artist, $title, $note));
    }

    #[Test]
    #[TestWith(['おもいで', 'おもかげ'])]
    #[TestWith(['さよなら', 'さくら'])]
    #[TestWith(['Звезда', 'Весна'])]
    public function it_tells_titles_in_other_scripts_apart(string $title, string $other): void
    {
        self::assertSame(1.0, $this->score(new TrackQuery('A', $title), 'A', $title));
        self::assertLessThan(0.65, $this->score(new TrackQuery('A', $title), 'A', $other));
    }

    #[Test]
    public function it_compares_very_long_names_quickly(): void
    {
        $start = microtime(true);
        $this->score(new TrackQuery(str_repeat('ab', 5000), str_repeat('ab', 5000)), str_repeat('ba', 5000), str_repeat('ba', 5000));

        self::assertLessThan(1.0, microtime(true) - $start);
    }

    #[Test]
    public function it_prefers_the_version_that_was_asked_for(): void
    {
        $query = new TrackQuery('Queen', 'Radio Ga Ga', versions: [VersionType::Live]);

        self::assertSame(1.0, $this->score($query, 'Queen', 'Radio Ga Ga (Live at Wembley)'));
        self::assertLessThan(0.8, $this->score($query, 'Queen', 'Radio Ga Ga'));
    }

    #[Test]
    public function it_matches_a_featured_artist_credited_as_a_main_one(): void
    {
        $query = new TrackQuery('Santana', 'Smooth', featuredArtists: ['Rob Thomas']);

        self::assertGreaterThan(0.8, $this->score($query, 'Santana & Rob Thomas', 'Smooth'));
    }

    #[Test]
    #[TestWith(['Prince', 'Prince & The Revolution'])]
    #[TestWith(['Tom Petty', 'Tom Petty and the Heartbreakers'])]
    #[TestWith(['Beyonce', 'Lady Gaga, Beyoncé'])]
    #[TestWith(['The Revolution', 'Prince & The Revolution'])]
    public function it_accepts_an_artist_named_in_a_longer_credit(string $artist, string $credit): void
    {
        self::assertSame(1.0, $this->score(new TrackQuery($artist, 'Song'), $credit, 'Song'));
    }

    #[Test]
    #[TestWith(['Prince', 'Prince Royce'])]
    #[TestWith(['Prince', 'Princess & Friends'])]
    #[TestWith(['Prince', 'Smooth Jazz All Stars Play Prince'])]
    #[TestWith(['Band', 'Sandy and Andy'])]
    public function it_does_not_accept_part_of_another_name(string $artist, string $credit): void
    {
        self::assertLessThan(0.8, $this->score(new TrackQuery($artist, 'Song'), $credit, 'Song'));
    }

    #[Test]
    public function it_prefers_a_closer_duration_and_album(): void
    {
        $query = new TrackQuery('A', 'B', album: 'Right Album', duration: 200.0);
        $scorer = new MatchScorer();
        $score = static fn(string $album, float $duration): float => $scorer->score($query, new TrackCandidate('x', '1', 'A', 'B', album: $album, duration: $duration));

        self::assertSame(1.0, $score('Right Album', 201.0));
        self::assertLessThan(1.0, $score('Other', 201.0));
        self::assertLessThan($score('Right Album', 220.0), $score('Right Album', 300.0));
    }

    #[Test]
    public function it_trusts_a_musicbrainz_id_only_when_a_name_agrees(): void
    {
        $query = new TrackQuery('Artist', 'Song', duration: 100.0, musicBrainzRecordingId: 'abc');
        $scorer = new MatchScorer();

        self::assertSame(1.0, $scorer->score($query, new TrackCandidate('x', 'abc', 'Artist', 'Song (Live)', duration: 300.0)));
        self::assertLessThan(0.8, $scorer->score($query, new TrackCandidate('x', 'abc', 'Nobody', 'Different')));
    }

    #[Test]
    #[TestWith(['Artist', 'Song'], 'both agree')]
    #[TestWith(['The Artist Band', 'Song'], 'a longer form of the artist')]
    #[TestWith(['宇多田ヒカル', 'Song'], 'the artist is in another alphabet')]
    #[TestWith(['Artist', 'Песня'], 'the title is in another alphabet')]
    public function it_trusts_an_isrc_when_the_names_agree(string $artist, string $title): void
    {
        $query = new TrackQuery('Artist', 'Song', isrc: 'USABC9912345', duration: 100.0);

        self::assertSame(1.0, new MatchScorer()->score($query, new TrackCandidate('x', '1', $artist, $title, duration: 300.0, isrcs: ['USABC9912345'])));
    }

    #[Test]
    #[TestWith(['Nobody', 'Different'])]
    #[TestWith(['Nobody', 'Song'], 'another artist')]
    #[TestWith(['Artist', 'Different'], 'another title')]
    #[TestWith(['Artist', 'Song Again'], 'a longer title')]
    #[TestWith(['宇多田ヒカル', 'Different'], 'nothing agrees')]
    #[TestWith(['宇多田ヒカル', '夜'], 'nothing can be compared')]
    #[TestWith(['Artist', '???'], 'a title without letters')]
    public function it_does_not_trust_an_isrc_when_a_name_disagrees(string $artist, string $title): void
    {
        $query = new TrackQuery('Artist', 'Song', isrc: 'USABC9912345');

        self::assertLessThan(0.8, new MatchScorer()->score($query, new TrackCandidate('x', '1', $artist, $title, isrcs: ['USABC9912345'])));
    }

    #[Test]
    #[TestWith(['ハハ', 'パパ'], 'Japanese')]
    #[TestWith(['दिन', 'दून'], 'Hindi')]
    #[TestWith(['ใกล้', 'ไกล'], 'Thai')]
    public function it_keeps_marks_that_make_another_letter(string $first, string $second): void
    {
        self::assertFalse(new MatchScorer()->areSameName($first, $second));
        self::assertTrue(new MatchScorer()->areSameName($first, $first));
    }

    #[Test]
    #[TestWith(['Beyoncé', 'BEYONCE'])]
    #[TestWith(['Ёлка', 'елка'])]
    #[TestWith(['Μίλα', 'Μιλα'])]
    public function it_ignores_accents(string $first, string $second): void
    {
        self::assertTrue(new MatchScorer()->areSameName($first, $second));
    }

    #[Test]
    #[TestWith(['Another Brick in the Wall, Pt. 2', 'Another Brick in the Wall, Pt. 1'])]
    #[TestWith(['I Want You', 'I Want You Back'])]
    #[TestWith(['I Want You Back', 'I Want You'])]
    #[TestWith(['あした', 'あなた'])]
    public function it_does_not_confuse_songs_with_similar_titles(string $title, string $other): void
    {
        self::assertLessThan(0.8, $this->score(new TrackQuery('A', $title), 'A', $other));
    }

    #[Test]
    #[TestWith(['Another Brick in the Wall', 'Another Brick in the Wall, Pt. 2'])]
    #[TestWith(['10,000 Reasons', '10000 Reasons'])]
    #[TestWith(["I Still Haven't Found What I'm Looking For", "I Haven't Found What I'm Looking For"])]
    public function it_allows_small_differences_in_long_titles(string $title, string $other): void
    {
        self::assertGreaterThanOrEqual(0.8, $this->score(new TrackQuery('A', $title), 'A', $other));
    }

    #[Test]
    public function it_reads_credits_with_a_comma_before_the_last_name(): void
    {
        self::assertSame(1.0, $this->score(new TrackQuery('David Bowie', 'Song'), 'Queen, and David Bowie', 'Song'));
    }

    private function score(TrackQuery $query, string $artist, string $title, ?string $note = null): float
    {
        return new MatchScorer()->score($query, new TrackCandidate('x', '1', $artist, $title, $note));
    }
}
