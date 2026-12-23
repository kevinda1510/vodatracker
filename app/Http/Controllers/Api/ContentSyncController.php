<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncContentMetrics;
use App\Models\Content;
use App\Models\ContentSyncLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentSyncController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $contents = Content::query()->where('user_id', $userId);
        $logs = ContentSyncLog::query()->whereHas('content', fn ($query) => $query->where('user_id', $userId));

        return response()->json([
            'data' => [
                'contents_by_status' => (clone $contents)->selectRaw('sync_status, COUNT(*) as total')->groupBy('sync_status')->pluck('total', 'sync_status'),
                'pending' => (clone $contents)->where('sync_status', 'pending')->count(),
                'failed' => (clone $contents)->where('sync_status', 'failed')->count(),
                'successful_jobs' => (clone $logs)->where('status', 'succeeded')->count(),
                'failed_jobs' => (clone $logs)->where('status', 'failed')->count(),
                'average_execution_time_ms' => (clone $logs)->whereNotNull('execution_time_ms')->avg('execution_time_ms'),
                'last_synced_at' => (clone $contents)->max('last_synced_at'),
                'last_error' => (clone $logs)->where('status', 'failed')->latest('synced_at')->value('error_message'),
            ],
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'status' => ['sometimes', 'in:succeeded,failed'],
        ]);

        $logs = ContentSyncLog::query()
            ->with('content:id,user_id,platform,title,content_url')
            ->whereHas('content', fn ($query) => $query->where('user_id', $request->user()->id))
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->latest('synced_at')
            ->paginate($validated['per_page'] ?? 50);

        return response()->json(['data' => $logs]);
    }

    public function bulk(Request $request): JsonResponse
    {
        $limit = min(100, max(1, (int) config('content-sync.bulk_limit', 50)));
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.$limit],
            'ids.*' => ['required', 'integer', 'distinct'],
        ]);

        $contents = $request->user()->contents()
            ->whereIn('id', $validated['ids'])
            ->where('is_active', true)
            ->get();

        if ($contents->count() !== count($validated['ids'])) {
            abort(JsonResponse::HTTP_NOT_FOUND, 'One or more active contents were not found.');
        }

        foreach ($contents as $content) {
            $content->update(['next_sync_at' => now(), 'sync_status' => 'pending', 'sync_error' => null]);
            SyncContentMetrics::dispatch($content->id);
        }

        if ($contents->isNotEmpty()) {
            DashboardAnalyticsController::invalidateCache($request->user()->id);
        }

        return response()->json([
            'data' => ['queued' => $contents->count()],
        ], JsonResponse::HTTP_ACCEPTED);
    }
}
