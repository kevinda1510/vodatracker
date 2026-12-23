<?php

namespace Tests\Unit;

use App\Services\ContentTracker\ContentUrl;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ContentUrlTest extends TestCase
{
    #[Test]
    public function it_normalizes_supported_urls_and_extracts_ids_from_canonical_paths(): void
    {
        $identity = (new ContentUrl)->normalize(
            'https://www.instagram.com/reel/AbC_123/?igsh=tracking-value',
        );

        $this->assertSame('instagram', $identity['platform']);
        $this->assertSame('https://www.instagram.com/reel/AbC_123', $identity['url']);
        $this->assertSame('AbC_123', $identity['external_id']);
        $this->assertSame(hash('sha256', $identity['url']), $identity['url_hash']);
    }

    #[Test]
    public function it_rejects_ip_literals_and_hosts_outside_the_platform_allowlist(): void
    {
        foreach ([
            'http://127.0.0.1/admin',
            'https://192.168.1.5/video',
            'https://instagram.com.attacker.example/reel/abc',
            'https://untrusted.tiktok.com/@creator/video/123',
            'http://localhost/reel/abc',
            'file://instagram.com/reel/abc',
            'https://user:pass@www.tiktok.com/@creator/video/123',
            'https://www.tiktok.com:8443/@creator/video/123',
            'https://www.tiktok.com\\@creator/video/123',
            'javascript:alert(1)',
        ] as $url) {
            try {
                (new ContentUrl)->normalize($url);
                $this->fail("Expected {$url} to be rejected.");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }
}
