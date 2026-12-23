<?php

namespace App\Jobs;

use App\Http\Controllers\Api\DashboardAnalyticsController;
use App\Models\Content;
use App\Models\ContentSyncLog;
use App\Services\ContentTracker\MetricsNormalizer;
use App\Services\ContentTracker\MetricsUpdater;
use App\Services\ContentTracker\YtDlpException;
use App\Services\ContentTracker\YtDlpService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncContentMetrics implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout;

    public int $uniqueFor = 900;

    private ?float $startedAt = null;

    public function __construct(public int $contentId)
    {
        $this->timeout = (int) config('content-sync.job_timeout', 150);
    }

    public function uniqueId(): string
    {
        return (string) $this->contentId;
    }

    /**
     * @return array<int, WithoutOverlapping>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping('content-sync:'.$this->contentId))
                ->expireAfter((int) config('content-sync.retry_after', 180))
                ->releaseAfter(15),
        ];
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(
        YtDlpService $ytDlp,
        MetricsNormalizer $normalizer,
        MetricsUpdater $updater,
    ): void {
        $content = Content::query()->find($this->contentId);

        if ($content === null || ! $content->is_active) {
            return;
        }

        $this->startedAt = microtime(true);
        $content->update(['sync_status' => 'running', 'sync_error' => null]);
        DashboardAnalyticsController::invalidateCache($content->user_id);

        $metadata = $normalizer->normalize($ytDlp->extract($content->content_url));
        $updates = array_filter([
            'title' => $metadata['title'],
            'description' => $metadata['description'],
            'thumbnail_url' => $metadata['thumbnail_url'],
            'creator_name' => $metadata['creator_name'],
            'published_at' => $metadata['published_at'],
        ], fn ($value) => $value !== null);

        if ($content->external_id === null && $metadata['external_id'] !== null) {
            $externalIdExists = Content::query()
                ->where('user_id', $content->user_id)
                ->where('platform', $content->platform)
                ->where('external_id', $metadata['external_id'])
                ->where('id', '<>', $content->id)
                ->exists();

            if (! $externalIdExists) {
                $updates['external_id'] = $metadata['external_id'];
            }
        }

        if ($updates !== []) {
            $content->update($updates);
        }

        $updater->update($content, $metadata['metrics']);
        $finishedAt = now();
        $content->update([
            'last_synced_at' => $finishedAt,
            'next_sync_at' => $this->nextSyncAt($content, $finishedAt),
            'sync_status' => 'succeeded',
            'sync_error' => null,
        ]);

        ContentSyncLog::query()->create([
            'content_id' => $content->id,
            'status' => 'succeeded',
            'execution_time_ms' => $this->executionTime(),
            'synced_at' => $finishedAt,
        ]);
        DashboardAnalyticsController::invalidateCache($content->user_id);

        Log::info('content_sync.succeeded', [
            'content_id' => $content->id,
            'execution_time_ms' => $this->executionTime(),
        ]);
    }

    public function failed(Throwable $exception): void
    {
        $content = Content::query()->find($this->contentId);

        if ($content === null) {
            return;
        }

        $message = $exception instanceof YtDlpException
            ? $exception->getMessage()
            : 'Synchronization failed due to an internal error.';
        $finishedAt = now();

        if ($content->sync_status !== 'succeeded') {
            $content->update([
                'sync_status' => 'failed',
                'sync_error' => $message,
                'next_sync_at' => $finishedAt->copy()->addMinutes(
                    max(1, (int) config('content-sync.new_interval', 30)),
                ),
            ]);
        }

        ContentSyncLog::query()->create([
            'content_id' => $content->id,
            'status' => 'failed',
            'execution_time_ms' => $this->executionTime(),
            'error_message' => $message,
            'synced_at' => $finishedAt,
        ]);
        DashboardAnalyticsController::invalidateCache($content->user_id);

        Log::warning('content_sync.failed', [
            'content_id' => $content->id,
            'exception' => $exception::class,
        ]);
    }

    private function nextSyncAt(Content $content, Carbon $now): Carbon
    {
        $ageInDays = $content->published_at?->diffInDays($now) ?? 0;
        $interval = match (true) {
            $ageInDays < 1 => config('content-sync.new_interval', 30),
            $ageInDays < 7 => config('content-sync.week_interval', 120),
            $ageInDays < 30 => config('content-sync.month_interval', 360),
            default => config('content-sync.old_interval', 1440),
        };

        return $now->copy()->addMinutes(max(1, (int) $interval));
    }

    private function executionTime(): int
    {
        return $this->startedAt === null
            ? 0
            : max(0, (int) round((microtime(true) - $this->startedAt) * 1000));
    }
}
