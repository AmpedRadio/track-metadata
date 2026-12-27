<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Recognition;

use AmpedRadio\TrackMetadata\Config\ProfilerConfig;
use AmpedRadio\TrackMetadata\Exception\InvalidArgumentException;
use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Exception\UnreadableFileException;
use AmpedRadio\TrackMetadata\Recognition\RecognitionStatus;
use AmpedRadio\TrackMetadata\Recognition\RecognizerInterface;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Tests\ArrayCache;
use AmpedRadio\TrackMetadata\Tests\FakeHttpClient;
use AmpedRadio\TrackMetadata\Tests\WavFile;
use AmpedRadio\TrackMetadata\TrackProfiler;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class TrackRecognitionTest extends TestCase
{
    private WavFile $wav;

    #[Override]
    protected function setUp(): void
    {
        $this->wav = new WavFile();
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->wav->cleanUp();
    }

    #[Test]
    #[TestWith(['Santana', 'Smooth'])]
    #[TestWith(['Santana feat. Rob Thomas', 'Smooth'])]
    #[TestWith(['Santana', 'Smooth (Remastered)'])]
    public function it_confirms_names_that_agree(string $artist, string $title): void
    {
        $profiler = $this->profiler($this->heard(isrcs: ['USABC9912345']));
        $track = $profiler->fromText($artist, $title);
        $result = $profiler->recognize($this->wav->create(), $track);

        self::assertSame(RecognitionStatus::Confirmed, $result->status);
        self::assertSame([$track->displayArtist, $track->displayTitle], [$result->track->displayArtist, $result->track->displayTitle]);
        self::assertSame($track->originalTitle, $result->track->originalTitle);
        self::assertSame('USABC9912345', $result->track->isrc);
        self::assertNull($result->track->album, 'Services often name a collection.');
    }

    #[Test]
    #[TestWith(['Santana', 'Maria Maria'])]
    #[TestWith(['Someone Else', 'Smooth'])]
    #[TestWith(['Santana', 'Smooth (Live)'])]
    public function it_keeps_names_that_the_sound_disagrees_with(string $artist, string $title): void
    {
        $profiler = $this->profiler($this->heard(isrcs: ['USABC9912345']));
        $track = $profiler->fromText($artist, $title);
        $result = $profiler->recognize($this->wav->create(), $track);

        self::assertSame(RecognitionStatus::Conflict, $result->status);
        self::assertSame($track, $result->track);
        self::assertSame('Smooth', $result->heard?->title);
    }

    #[Test]
    public function it_fills_in_names_that_are_missing(): void
    {
        $profiler = $this->profiler($this->heard(note: 'Live'));
        $result = $profiler->recognize($this->wav->create(), $profiler->fromFile($this->wav->create(), '01.wav'));

        self::assertSame(RecognitionStatus::Named, $result->status);
        self::assertSame(['Santana', 'Smooth'], [$result->track->artist, $result->track->title]);
        self::assertSame('Smooth (Live)', $result->track->displayTitle);
        self::assertNotNull($result->track->file);
    }

    #[Test]
    #[TestWith(['AUD0001.wav', RecognitionStatus::Named, 'Smooth'])]
    #[TestWith(['Smooth.wav', RecognitionStatus::Named, 'Smooth'])]
    #[TestWith(['Smooth (Live).wav', RecognitionStatus::Conflict, 'Smooth (Live)'])]
    #[TestWith(['Someone - Song.wav', RecognitionStatus::Conflict, 'Song'])]
    public function it_only_replaces_a_filename_that_says_nothing_about_the_song(string $filename, RecognitionStatus $status, string $title): void
    {
        $profiler = $this->profiler($this->heard());
        $path = $this->wav->create();
        $result = $profiler->recognize($path, $profiler->fromFile($path, $filename));

        self::assertSame($status, $result->status);
        self::assertSame($title, $result->track->displayTitle);
    }

    #[Test]
    #[TestWith(['Smooth', RecognitionStatus::Named, 'Santana'])]
    #[TestWith(['Something Else', RecognitionStatus::Conflict, null])]
    public function it_compares_the_title_when_only_the_artist_is_missing(string $title, RecognitionStatus $status, ?string $artist): void
    {
        $path = $this->wav->create(['LIST' => WavFile::info(['INAM' => $title])]);
        $result = $this->profiler($this->heard())->recognize($path);

        self::assertSame($status, $result->status);
        self::assertSame($artist, $result->track->artist);
    }

    #[Test]
    #[TestWith([200.0, 'USABC9912345'])]
    #[TestWith([260.0, null])]
    public function it_only_takes_the_code_of_a_recording_with_the_same_length(float $duration, ?string $isrc): void
    {
        $profiler = $this->profiler($this->heard(isrcs: ['USABC9912345'], duration: 205.0));
        $result = $profiler->recognize($this->wav->create(), $profiler->fromText('Santana', 'Smooth', duration: $duration));

        self::assertSame(RecognitionStatus::Confirmed, $result->status);
        self::assertSame($isrc, $result->track->isrc);
    }

    #[Test]
    public function it_reports_songs_that_are_unknown_and_services_that_are_down(): void
    {
        $down = self::createStub(RecognizerInterface::class);
        $down->method('recognize')->willThrowException(new SourceUnavailableException('Too busy.'));
        $failed = new TrackProfiler(new ProfilerConfig(recognizer: $down))->recognize($this->wav->create());

        self::assertSame(RecognitionStatus::Unknown, $this->profiler(null)->recognize($this->wav->create())->status);
        self::assertSame([RecognitionStatus::Unavailable, 'Too busy.'], [$failed->status, $failed->problem]);
    }

    #[Test]
    public function it_does_not_send_jingles(): void
    {
        $recognizer = $this->createMock(RecognizerInterface::class);
        $recognizer->expects(self::once())->method('recognize')->willReturn(null);
        $profiler = new TrackProfiler(new ProfilerConfig(recognizer: $recognizer));
        $path = $this->wav->create(['cart' => WavFile::cart('Morning Sting', 'Station', 'JINGLE')]);

        self::assertSame(RecognitionStatus::Skipped, $profiler->recognize($path)->status);
        self::assertSame(RecognitionStatus::Unknown, $profiler->recognize($path, evenIfNotSong: true)->status);
    }

    #[Test]
    public function it_asks_once_for_the_same_file(): void
    {
        foreach ([$this->heard(), null] as $heard) {
            $recognizer = $this->createMock(RecognizerInterface::class);
            $recognizer->method('name')->willReturn('test');
            $recognizer->expects(self::exactly(2))->method('recognize')->willReturn($heard);
            $profiler = new TrackProfiler(new ProfilerConfig(recognizer: $recognizer), cache: new ArrayCache());
            $track = $profiler->fromText('Santana', 'Smooth');
            $first = $profiler->recognize($this->wav->create(), $track);

            self::assertEquals($first, $profiler->recognize($this->wav->create(), $track));
            $profiler->recognize($this->wav->create(), $track, country: 'CA');
        }
    }

    #[Test]
    public function it_uses_audd_when_there_is_a_token(): void
    {
        $http = new FakeHttpClient(['api.audd.io' => [['status' => 'success', 'result' => ['artist' => 'Santana', 'title' => 'Smooth']]]]);
        $profiler = new TrackProfiler(new ProfilerConfig(auddToken: 'token'), httpClient: $http);

        self::assertSame('audd', $profiler->recognize($this->wav->create())->heard?->source);
    }

    #[Test]
    public function it_needs_a_service(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TrackProfiler(new ProfilerConfig(auddToken: ''))->recognize($this->wav->create());
    }

    #[Test]
    public function it_only_sends_local_audio_files(): void
    {
        $recognizer = $this->createMock(RecognizerInterface::class);
        $recognizer->expects(self::never())->method('recognize');
        $profiler = new TrackProfiler(new ProfilerConfig(recognizer: $recognizer));

        foreach (['http://localhost/song.mp3', __FILE__] as $path) {
            try {
                $profiler->recognize($path, $profiler->fromText('Artist', 'Song'));
                self::fail('Expected the file to be refused.');
            } catch (UnreadableFileException $exception) {
                self::assertStringContainsString($path, $exception->getMessage());
            }
        }
    }

    /**
     * @param list<string> $isrcs
     */
    private function heard(?string $note = null, array $isrcs = [], ?float $duration = null): TrackCandidate
    {
        return new TrackCandidate('test', '1', 'Santana', 'Smooth', note: $note, album: 'Now 44', duration: $duration, isrcs: $isrcs);
    }

    private function profiler(?TrackCandidate $heard): TrackProfiler
    {
        $recognizer = self::createStub(RecognizerInterface::class);
        $recognizer->method('recognize')->willReturn($heard);

        return new TrackProfiler(new ProfilerConfig(recognizer: $recognizer));
    }
}
