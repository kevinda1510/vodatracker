<?php

namespace Tests\Unit;

use App\Services\ContentTracker\ContentUrl;
use App\Services\ContentTracker\YtDlpException;
use App\Services\ContentTracker\YtDlpService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class YtDlpServiceTest extends TestCase
{
    #[Test]
    public function it_reports_a_safe_error_when_the_executable_cannot_start(): void
    {
        config(['services.ytdlp.path' => 'C:\\missing-tools\\yt-dlp.exe']);

        try {
            (new YtDlpService(new ContentUrl))->extract('https://www.instagram.com/reel/AbC_123');
            $this->fail('A missing executable should fail explicitly.');
        } catch (YtDlpException $exception) {
            $this->assertSame('yt-dlp could not be started; verify YTDLP_PATH.', $exception->getMessage());
        }
    }

    #[Test]
    public function it_rejects_a_non_positive_timeout(): void
    {
        config(['services.ytdlp.timeout' => 0]);

        $this->expectException(YtDlpException::class);
        $this->expectExceptionMessage('YTDLP_TIMEOUT must be a positive number of seconds.');

        (new YtDlpService(new ContentUrl))->timeoutSeconds();
    }

    #[Test]
    public function it_resolves_an_existing_absolute_executable_path(): void
    {
        config(['services.ytdlp.path' => PHP_BINARY]);

        $this->assertSame(PHP_BINARY, (new YtDlpService(new ContentUrl))->executablePath());
    }

    #[Test]
    public function the_readiness_command_does_not_report_ready_when_the_executable_is_missing(): void
    {
        config(['services.ytdlp.path' => 'C:\\missing-tools\\yt-dlp.exe']);

        $this->artisan('content:check-ytdlp')
            ->expectsOutputToContain('Executable: NOT FOUND')
            ->expectsOutputToContain('Status: NOT READY')
            ->assertFailed();
    }
}
