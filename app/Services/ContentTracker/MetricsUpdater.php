<?php

namespace App\Services\ContentTracker;

use App\Http\Controllers\Api\DashboardAnalyticsController;
use App\Models\Content;
use App\Models\ContentMetric;
use Illuminate\Support\Facades\DB;

class MetricsUpdater
{
    /**
     * @param  array{views: ?int, likes: ?int, comments: ?int, shares: ?int, reposts?: ?int, saves: ?int}  $incoming
     */
    public function update(Content $content, array $incoming): bool
    {
        $changed = DB::transaction(function () use ($content, $incoming): bool {
            $lockedContent = Content::query()->lockForUpdate()->findOrFail($content->id);
            $current = ContentMetric::query()
                ->where('content_id', $lockedContent->id)
                ->lockForUpdate()
                ->first();

            $columns = ['views', 'likes', 'comments', 'shares', 'reposts', 'saves'];
            $snapshot = [];
            $changed = $current === null;

            foreach ($columns as $column) {
                $previous = $current?->{$column};
                $value = $incoming[$column] ?? null;

                if ($value !== null && $value !== $previous) {
                    $changed = true;
                }

                $snapshot[$column] = $value ?? $previous;
            }

            if (! $changed) {
                return false;
            }

            if (count(array_filter($snapshot, fn ($value) => $value !== null)) === 0) {
                return false;
            }

            $snapshot['engagement_rate'] = MetricsNormalizer::calculateEngagementRate($snapshot);
            $now = now();

            ContentMetric::query()->updateOrCreate(
                ['content_id' => $lockedContent->id],
                [...$snapshot, 'updated_at' => $now],
            );

            $lockedContent->metricHistories()->create([
                ...$snapshot,
                'recorded_at' => $now,
                'created_at' => $now,
            ]);

            return true;
        });

        if ($changed) {
            DashboardAnalyticsController::invalidateCache($content->user_id);
        }

        return $changed;
    }
}
