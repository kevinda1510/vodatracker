<?php

namespace App\Console\Commands;

use App\Jobs\SyncContentMetrics;
use App\Models\Content;
use Illuminate\Console\Command;

class DispatchContentSync extends Command
{
    protected $signature = 'content:dispatch-sync';

    protected $description = 'Queue a bounded batch of due content metric synchronizations';

    public function handle(): int
    {
        $limit = min(500, max(1, (int) config('content-sync.batch_size', 50)));
        $contentIds = Content::query()
            ->where('is_active', true)
            ->where(function ($query): void {
                $query->whereNull('next_sync_at')->orWhere('next_sync_at', '<=', now());
            })
            ->orderBy('next_sync_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        foreach ($contentIds as $contentId) {
            SyncContentMetrics::dispatch((int) $contentId);
        }

        $this->info("Queued {$contentIds->count()} content sync job(s).");

        return self::SUCCESS;
    }
}
