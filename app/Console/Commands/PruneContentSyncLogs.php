<?php

namespace App\Console\Commands;

use App\Models\ContentSyncLog;
use Illuminate\Console\Command;

class PruneContentSyncLogs extends Command
{
    protected $signature = 'content:prune-logs';

    protected $description = 'Delete content sync logs older than the configured retention period';

    public function handle(): int
    {
        $days = (int) config('content-sync.log_retention_days', 90);

        if ($days < 1) {
            $this->info('Log retention cleanup is disabled.');

            return self::SUCCESS;
        }

        $deleted = ContentSyncLog::query()
            ->where('synced_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Deleted {$deleted} old content sync log(s).");

        return self::SUCCESS;
    }
}
