<?php

namespace Tests\Unit;

use App\Services\ContentTracker\MetricsNormalizer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MetricsNormalizerTest extends TestCase
{
    #[Test]
    public function it_keeps_unavailable_counts_null_and_does_not_infer_shares_from_reposts(): void
    {
        $normalized = (new MetricsNormalizer)->normalize([
            'view_count' => 0,
            'like_count' => -5,
            'comment_count' => null,
            'repost_count' => 17,
        ]);

        $this->assertSame(0, $normalized['metrics']['views']);
        $this->assertNull($normalized['metrics']['likes']);
        $this->assertNull($normalized['metrics']['comments']);
        $this->assertNull($normalized['metrics']['shares']);
        $this->assertSame(17, $normalized['metrics']['reposts']);
        $this->assertNull($normalized['metrics']['engagement_rate']);
    }

    #[Test]
    public function it_parses_metadata_and_rejects_unsafe_thumbnail_urls(): void
    {
        $normalizer = new MetricsNormalizer;
        $normalized = $normalizer->normalize([
            'id' => '123456',
            'title' => '  Sample video  ',
            'uploader' => 'creator_name',
            'thumbnail' => 'javascript:alert(1)',
            'upload_date' => '20261201',
        ]);

        $this->assertSame('123456', $normalized['external_id']);
        $this->assertSame('Sample video', $normalized['title']);
        $this->assertSame('creator_name', $normalized['creator_name']);
        $this->assertNull($normalized['thumbnail_url']);
        $this->assertSame('2026-12-01 00:00:00', $normalized['published_at']);
    }

    #[Test]
    public function it_computes_engagement_only_when_all_required_counts_are_available(): void
    {
        $normalizer = new MetricsNormalizer;
        $complete = $normalizer->normalize([
            'view_count' => 100,
            'like_count' => 10,
            'comment_count' => 5,
            'share_count' => 5,
            'bookmark_count' => 3,
        ]);
        $incomplete = $normalizer->normalize([
            'view_count' => 100,
            'like_count' => 10,
            'comment_count' => 5,
        ]);

        $this->assertSame(20.0, $complete['metrics']['engagement_rate']);
        $this->assertSame(3, $complete['metrics']['saves']);
        $this->assertNull($incomplete['metrics']['engagement_rate']);
    }
}
