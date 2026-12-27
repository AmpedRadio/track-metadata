<?php

declare(strict_types=1);

namespace AmpedRadio\TrackMetadata\Tests\Unit\Source;

use AmpedRadio\TrackMetadata\Exception\SourceUnavailableException;
use AmpedRadio\TrackMetadata\Link\ArtworkLink;
use AmpedRadio\TrackMetadata\Link\Service;
use AmpedRadio\TrackMetadata\Link\ServiceLink;
use AmpedRadio\TrackMetadata\Source\CachedSource;
use AmpedRadio\TrackMetadata\Source\CandidateNormalizer;
use AmpedRadio\TrackMetadata\Source\SourceCache;
use AmpedRadio\TrackMetadata\Source\SourceInterface;
use AmpedRadio\TrackMetadata\Source\TrackCandidate;
use AmpedRadio\TrackMetadata\Source\TrackQuery;
use AmpedRadio\TrackMetadata\Tests\ArrayCache;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CachedSourceTest extends TestCase
{
    private ArrayCache $cache;

    #[Override]
    protected function setUp(): void
    {
        $this->cache = new ArrayCache();
    }

    #[Test]
    public function it_asks_the_source_once_and_returns_the_same_answer(): void
    {
        $candidate = $this->candidate();
        $source = $this->createMock(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->expects(self::once())->method('search')->willReturn([$candidate]);
        $source->expects(self::once())->method('complete')->willReturn($candidate);
        $cached = new CachedSource($source, new SourceCache($this->cache, ttl: 3600));
        $query = new TrackQuery('Artist', 'Song');

        self::assertEquals([$candidate], $cached->search($query));
        self::assertEquals([$candidate], $cached->search($query));
        self::assertEquals($candidate, $cached->complete($candidate));
        self::assertEquals($candidate, $cached->complete($candidate));
        self::assertSame([3600, 3600], array_values($this->cache->ttls));
    }

    #[Test]
    public function it_leaves_out_unsafe_addresses_from_a_shared_cache(): void
    {
        $candidate = new CandidateNormalizer()->fromArray([
            'source' => 'test',
            'id' => '1',
            'artist' => 'Artist',
            'title' => 'Song',
            'year' => INF,
            'links' => [['service' => 'spotify', 'url' => 'javascript:alert(1)', 'source' => 'test']],
            'artwork' => [['url' => 'data:text/html,x', 'size' => 100, 'source' => 'test']],
        ]);

        self::assertEquals(new TrackCandidate('test', '1', 'Artist', 'Song'), $candidate);
    }

    #[Test]
    public function it_stores_only_plain_values_under_portable_keys(): void
    {
        $this->cached([$this->candidate()])->search(new TrackQuery('Artist', 'Song'));

        self::assertCount(1, $this->cache->values);

        foreach ($this->cache->values as $key => $value) {
            self::assertMatchesRegularExpression('/^[A-Za-z0-9_.]{1,64}$/', $key);
            self::assertSame($value, json_decode(json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), true));
        }
    }

    #[Test]
    public function it_keeps_different_queries_and_sources_apart(): void
    {
        $this->cached([], 'one')->search(new TrackQuery('Artist', 'Song'));
        $this->cached([], 'one')->search(new TrackQuery('Artist', 'Song', country: 'CA'));
        $this->cached([], 'two')->search(new TrackQuery('Artist', 'Song'));

        self::assertCount(3, $this->cache->values);
    }

    #[Test]
    public function it_remembers_an_empty_answer_for_a_day_at_most(): void
    {
        $source = $this->createMock(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->expects(self::once())->method('search')->willReturn([]);
        $cached = new CachedSource($source, new SourceCache($this->cache, ttl: 604_800));

        $answers = [$cached->search(new TrackQuery('Artist', 'Song')), $cached->search(new TrackQuery('Artist', 'Song'))];

        self::assertSame([[], []], $answers);
        self::assertSame([86_400], array_values($this->cache->ttls));
    }

    #[Test]
    public function it_does_not_remember_failures(): void
    {
        $source = self::createStub(SourceInterface::class);
        $source->method('name')->willReturn('test');
        $source->method('search')->willThrowException(new SourceUnavailableException('Busy'));

        try {
            new CachedSource($source, new SourceCache($this->cache, ttl: 3600))->search(new TrackQuery('Artist', 'Song'));
            self::fail('Expected the failure to be passed on.');
        } catch (SourceUnavailableException) {
            self::assertSame([], $this->cache->values);
        }
    }

    /**
     * @param list<TrackCandidate> $answer
     */
    private function cached(array $answer, string $name = 'test'): CachedSource
    {
        $source = self::createStub(SourceInterface::class);
        $source->method('name')->willReturn($name);
        $source->method('search')->willReturn($answer);

        return new CachedSource($source, new SourceCache($this->cache, ttl: 3600));
    }

    /**
     * Every field has a value, so that a forgotten one makes the tests fail.
     */
    private function candidate(): TrackCandidate
    {
        return new TrackCandidate(
            source: 'test',
            id: '1',
            artist: 'Artist',
            title: 'Song',
            note: 'live',
            album: 'Album',
            isOriginalAlbum: true,
            releaseGroupId: 'group',
            releaseId: 'release',
            artistId: 'artist',
            duration: 180.5,
            year: 1999,
            genre: 'Rock',
            isrcs: ['USABC9912345'],
            links: [new ServiceLink(Service::Spotify, 'https://open.spotify.com/track/1', 'test')],
            artwork: [new ArtworkLink('https://example.com/1.jpg', 600, 'test'), new ArtworkLink('https://example.com/2.jpg', null, 'test')],
            releaseCount: 7,
        );
    }
}
