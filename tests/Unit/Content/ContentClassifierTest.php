<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Content;

use AmpedRadio\TrackMetadata\Audio\AudioFile;
use AmpedRadio\TrackMetadata\Audio\AudioFormat;
use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Content\ContentClassifier;
use AmpedRadio\TrackMetadata\Content\ContentType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ContentClassifierTest extends TestCase
{
    #[Test]
    #[TestWith(['cart', 'category', 'COMM', ContentType::NotSong])]
    #[TestWith(['cart', 'classification', 'Jingles', ContentType::NotSong])]
    #[TestWith(['id3v2', 'genre', 'Promo', ContentType::NotSong])]
    #[TestWith(['id3v2', 'content_group_description', 'Station ID', ContentType::NotSong])]
    #[TestWith(['cart', 'category', 'MUS', ContentType::Song])]
    #[TestWith(['id3v2', 'genre', 'Jazz', ContentType::Unknown])]
    #[TestWith(['id3v2', 'genre', 'New Wave', ContentType::Unknown])]
    #[TestWith(['id3v2', 'title', 'Commercial', ContentType::Unknown])]
    #[TestWith(['asf', 'category', 'Jingle', ContentType::NotSong])]
    public function it_checks_category_fields_for_whole_values(string $source, string $name, string $value, ContentType $expected): void
    {
        $file = new AudioFile(AudioFormat::Wav, 1.0, [$source => [$name => [$value]]]);

        self::assertSame($expected, new ContentClassifier(new ProfilerConfig())->classify($file)->type);
    }

    #[Test]
    public function it_lets_a_blocked_value_win_and_says_why(): void
    {
        $file = new AudioFile(AudioFormat::Wav, 1.0, ['cart' => ['category' => ['Song'], 'classification' => ['JINGLE']]]);
        $result = new ContentClassifier(new ProfilerConfig())->classify($file);

        self::assertSame(ContentType::NotSong, $result->type);
        self::assertSame('cart classification: JINGLE', $result->reason);
    }

    #[Test]
    public function it_accepts_custom_values(): void
    {
        $file = new AudioFile(AudioFormat::Wav, 1.0, ['cart' => ['category' => ['Imaging']]]);

        self::assertSame(ContentType::NotSong, new ContentClassifier(new ProfilerConfig(notSongCategories: ['imaging']))->classify($file)->type);
    }
}
