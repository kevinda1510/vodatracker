<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Content;
use App\Models\ContentMetric;
use App\Models\ContentMetricHistory;
use App\Models\ContentSyncLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardAnalyticsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'platform' => ['sometimes', Rule::in(['tiktok', 'instagram'])],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
        ]);

        $userId = $request->user()->id;
        $platform = $validated['platform'] ?? null;
        $dateFrom = isset($validated['date_from']) ? Carbon::parse($validated['date_from'])->startOfDay() : null;
        $dateTo = isset($validated['date_to']) ? Carbon::parse($validated['date_to'])->endOfDay() : null;

        $version = self::cacheVersion($userId);
        $filterKey = md5(json_encode([
            'platform' => $platform,
            'date_from' => $dateFrom?->toIso8601String(),
            'date_to' => $dateTo?->toIso8601String(),
        ]));
        $cacheKey = "content-dashboard:{$userId}:v{$version}:{$filterKey}";

        $data = Cache::remember(
            $cacheKey,
            now()->addSeconds(max(1, (int) config('content-sync.cache_ttl', 300))),
            fn (): array => $this->analytics($userId, $platform, $dateFrom, $dateTo),
        );

        return response()->json(['data' => $data]);
    }

    public static function invalidateCache(int $userId): void
    {
        $versionKey = 'content-dashboard-version:'.$userId;
        $next = ((int) Cache::get($versionKey, 1)) + 1;
        Cache::forever($versionKey, $next);
        Cache::forget('content-dashboard:'.$userId);
    }

    private static function cacheVersion(int $userId): int
    {
        return (int) Cache::get('content-dashboard-version:'.$userId, 1);
    }

    /**
     * @return array<string, mixed>
     */
    private function analytics(int $userId, ?string $platform, ?Carbon $dateFrom, ?Carbon $dateTo): array
    {
        $contentsBase = Content::query()
            ->where('user_id', $userId)
            ->when($platform !== null, fn ($query) => $query->where('platform', $platform))
            ->when($dateFrom !== null, fn ($query) => $query->where('created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->where('created_at', '<=', $dateTo));

        $contentSummary = (clone $contentsBase)
            ->selectRaw('COUNT(*) as total_contents')
            ->selectRaw('MAX(last_synced_at) as last_synced_at')
            ->selectRaw("SUM(CASE WHEN sync_status = 'failed' THEN 1 ELSE 0 END) as failed_contents")
            ->first();

        $metrics = ContentMetric::query()
            ->join('contents', 'contents.id', '=', 'content_metrics.content_id')
            ->where('contents.user_id', $userId)
            ->when($platform !== null, fn ($query) => $query->where('contents.platform', $platform))
            ->when($dateFrom !== null, fn ($query) => $query->where('contents.created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->where('contents.created_at', '<=', $dateTo))
            ->selectRaw('SUM(views) as views')
            ->selectRaw('SUM(likes) as likes')
            ->selectRaw('SUM(comments) as comments')
            ->selectRaw('SUM(shares) as shares')
            ->selectRaw('SUM(reposts) as reposts')
            ->selectRaw('AVG(engagement_rate) as engagement_rate')
            ->first();

        $trendFrom = $dateFrom ?? now()->subDays(30);
        $trendTo = $dateTo ?? now();

        $dailyHistoryIds = ContentMetricHistory::query()
            ->join('contents', 'contents.id', '=', 'content_metric_histories.content_id')
            ->where('contents.user_id', $userId)
            ->when($platform !== null, fn ($query) => $query->where('contents.platform', $platform))
            ->where('content_metric_histories.recorded_at', '>=', $trendFrom)
            ->where('content_metric_histories.recorded_at', '<=', $trendTo)
            ->selectRaw('content_metric_histories.content_id, DATE(content_metric_histories.recorded_at) as date')
            ->selectRaw('MAX(content_metric_histories.id) as history_id')
            ->groupBy('content_metric_histories.content_id')
            ->groupByRaw('DATE(content_metric_histories.recorded_at)');

        $trend = DB::query()
            ->fromSub($dailyHistoryIds, 'daily_history')
            ->join('content_metric_histories', 'content_metric_histories.id', '=', 'daily_history.history_id')
            ->select('daily_history.date')
            ->selectRaw('SUM(content_metric_histories.views) as views')
            ->selectRaw('AVG(content_metric_histories.engagement_rate) as engagement_rate')
            ->groupBy('daily_history.date')
            ->orderBy('daily_history.date')
            ->get();

        $topContents = Content::query()
            ->leftJoin('content_metrics', 'contents.id', '=', 'content_metrics.content_id')
            ->where('contents.user_id', $userId)
            ->when($platform !== null, fn ($query) => $query->where('contents.platform', $platform))
            ->when($dateFrom !== null, fn ($query) => $query->where('contents.created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->where('contents.created_at', '<=', $dateTo))
            ->orderByDesc('content_metrics.views')
            ->limit(10)
            ->get([
                'contents.id',
                'contents.platform',
                'contents.title',
                'contents.content_url as url',
                'content_metrics.views',
                'content_metrics.engagement_rate',
            ]);

        $logs = ContentSyncLog::query()
            ->join('contents', 'contents.id', '=', 'content_sync_logs.content_id')
            ->where('contents.user_id', $userId)
            ->when($platform !== null, fn ($query) => $query->where('contents.platform', $platform))
            ->when($dateFrom !== null, fn ($query) => $query->where('contents.created_at', '>=', $dateFrom))
            ->when($dateTo !== null, fn ($query) => $query->where('contents.created_at', '<=', $dateTo));

        $logSummary = (clone $logs)
            ->selectRaw("SUM(CASE WHEN content_sync_logs.status = 'failed' THEN 1 ELSE 0 END) as failed_jobs")
            ->selectRaw('AVG(content_sync_logs.execution_time_ms) as average_execution_time_ms')
            ->first();

        return [
            'total_contents' => (int) ($contentSummary->total_contents ?? 0),
            'total_views' => $metrics?->views !== null ? (int) $metrics->views : null,
            'total_likes' => $metrics?->likes !== null ? (int) $metrics->likes : null,
            'total_comments' => $metrics?->comments !== null ? (int) $metrics->comments : null,
            'total_shares' => $metrics?->shares !== null ? (int) $metrics->shares : null,
            'total_reposts' => $metrics?->reposts !== null ? (int) $metrics->reposts : null,
            'average_engagement_rate' => $metrics?->engagement_rate !== null ? round((float) $metrics->engagement_rate, 4) : null,
            'views_trend' => $trend->map(fn ($row) => [
                'date' => $row->date,
                'views' => $row->views !== null ? (int) $row->views : null,
                'engagement_rate' => $row->engagement_rate !== null ? round((float) $row->engagement_rate, 4) : null,
            ])->values(),
            'engagement_trend' => $trend->map(fn ($row) => [
                'date' => $row->date,
                'engagement_rate' => $row->engagement_rate !== null ? round((float) $row->engagement_rate, 4) : null,
            ])->values(),
            'top_contents' => $topContents,
            'last_synced_at' => $contentSummary->last_synced_at ?? null,
            'sync_status' => (clone $contentsBase)
                ->selectRaw('sync_status, COUNT(*) as total')
                ->groupBy('sync_status')
                ->pluck('total', 'sync_status'),
            'failed_contents' => (int) ($contentSummary->failed_contents ?? 0),
            'failed_jobs' => (int) ($logSummary->failed_jobs ?? 0),
            'average_execution_time_ms' => $logSummary?->average_execution_time_ms !== null
                ? round((float) $logSummary->average_execution_time_ms, 2)
                : null,
            'last_error' => (clone $logs)
                ->where('content_sync_logs.status', 'failed')
                ->latest('content_sync_logs.synced_at')
                ->value('content_sync_logs.error_message'),
        ];
    }
}
