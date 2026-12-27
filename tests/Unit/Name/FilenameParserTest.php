<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Name;

use AmpedRadio\TrackMetadata\Name\ArtistTitle;
use AmpedRadio\TrackMetadata\Name\FilenameParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class FilenameParserTest extends TestCase
{
    #[Test]
    #[TestWith(['/music/Nina Simone - Feeling Good.mp3', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['C:\music\Nina Simone - Feeling Good.mp3', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['Nina_Simone_-_Feeling_Good.wav', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['01 - Nina Simone - Feeling Good.flac', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['101 - Nina Simone - Feeling Good.flac', 'Nina Simone', 'Feeling Good'])]
    #[TestWith(['07. Feeling Good.flac', null, 'Feeling Good'])]
    #[TestWith(['07 Feeling Good.flac', null, 'Feeling Good'])]
    #[TestWith(['311 - Down.mp3', '311', 'Down'])]
    #[TestWith(['50 Cent - In Da Club.mp3', '50 Cent', 'In Da Club'])]
    #[TestWith(['99 Luftballons.mp3', null, '99 Luftballons'])]
    #[TestWith(['.mp3', null, null])]
    public function it_guesses_the_artist_and_title(string $filename, ?string $artist, ?string $title): void
    {
        self::assertEquals(new ArtistTitle(artist: $artist, title: $title), new FilenameParser()->parse($filename));
    }
}
