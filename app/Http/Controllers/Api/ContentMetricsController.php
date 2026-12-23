<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncContentMetrics;
use App\Models\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentMetricsController extends Controller
{
    public function show(Request $request, int $id): JsonResponse
    {
        $content = $this->ownedContent($request, $id);
        $metrics = $content->metrics()->first();

        return response()->json([
            'data' => [
                'content_id' => $content->id,
                'metrics' => $metrics,
            ],
        ]);
    }

    public function history(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $history = $this->ownedContent($request, $id)
            ->metricHistories()
            ->latest('recorded_at')
            ->paginate($validated['per_page'] ?? 50);

        return response()->json(['data' => $history]);
    }

    public function sync(Request $request, int $id): JsonResponse
    {
        $content = $this->ownedContent($request, $id);

        abort_unless($content->is_active, JsonResponse::HTTP_UNPROCESSABLE_ENTITY, 'Inactive content cannot be synchronized.');

        $content->update(['next_sync_at' => now(), 'sync_status' => 'pending', 'sync_error' => null]);
        SyncContentMetrics::dispatch($content->id);
        DashboardAnalyticsController::invalidateCache($content->user_id);

        return response()->json([
            'data' => [
                'content_id' => $content->id,
                'sync_status' => 'pending',
            ],
        ], JsonResponse::HTTP_ACCEPTED);
    }

    private function ownedContent(Request $request, int $id): Content
    {
        return $request->user()->contents()->whereKey($id)->firstOrFail();
    }
}
