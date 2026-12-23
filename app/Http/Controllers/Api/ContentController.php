<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ContentResource;
use App\Jobs\SyncContentMetrics;
use App\Models\Content;
use App\Models\User;
use App\Services\ContentTracker\ContentUrl;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class ContentController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'platform' => ['sometimes', Rule::in(['tiktok', 'instagram'])],
            'sync_status' => ['sometimes', Rule::in(['pending', 'running', 'succeeded', 'failed'])],
            'is_active' => ['sometimes', 'boolean'],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date', 'after_or_equal:date_from'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $contents = $request->user()->contents()
            ->with('metrics')
            ->when(isset($validated['platform']), fn ($query) => $query->where('platform', $validated['platform']))
            ->when(isset($validated['sync_status']), fn ($query) => $query->where('sync_status', $validated['sync_status']))
            ->when(array_key_exists('is_active', $validated), fn ($query) => $query->where('is_active', $validated['is_active']))
            ->when(isset($validated['date_from']), fn ($query) => $query->where('created_at', '>=', Carbon::parse($validated['date_from'])->startOfDay()))
            ->when(isset($validated['date_to']), fn ($query) => $query->where('created_at', '<=', Carbon::parse($validated['date_to'])->endOfDay()))
            ->latest('id')
            ->paginate($validated['per_page'] ?? 20);

        return ContentResource::collection($contents);
    }

    public function store(Request $request, ContentUrl $contentUrl): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
        ]);

        $identity = $contentUrl->normalize($validated['url']);
        /** @var User $user */
        $user = $request->user();
        $existing = $user->contents()
            ->where('platform', $identity['platform'])
            ->where(function ($query) use ($identity): void {
                $query->where('url_hash', $identity['url_hash']);
                if ($identity['external_id'] !== null) {
                    $query->orWhere('external_id', $identity['external_id']);
                }
            })
            ->first();

        if ($existing !== null) {
            return (new ContentResource($existing->load('metrics')))
                ->response()
                ->setStatusCode(JsonResponse::HTTP_OK);
        }

        try {
            $content = $user->contents()->create([
                'platform' => $identity['platform'],
                'external_id' => $identity['external_id'],
                'content_url' => $identity['url'],
                'url_hash' => $identity['url_hash'],
                'next_sync_at' => now(),
                'sync_status' => 'pending',
            ]);
        } catch (QueryException $exception) {
            $existing = $user->contents()
                ->where('platform', $identity['platform'])
                ->where(function ($query) use ($identity): void {
                    $query->where('url_hash', $identity['url_hash']);
                    if ($identity['external_id'] !== null) {
                        $query->orWhere('external_id', $identity['external_id']);
                    }
                })
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            return (new ContentResource($existing->load('metrics')))
                ->response()
                ->setStatusCode(JsonResponse::HTTP_OK);
        }

        SyncContentMetrics::dispatch($content->id);
        DashboardAnalyticsController::invalidateCache($user->id);

        return (new ContentResource($content->load('metrics')))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function show(Request $request, int $id): ContentResource
    {
        return new ContentResource($this->ownedContent($request, $id)->load('metrics'));
    }

    private function ownedContent(Request $request, int $id): Content
    {
        return $request->user()->contents()->whereKey($id)->firstOrFail();
    }
}
