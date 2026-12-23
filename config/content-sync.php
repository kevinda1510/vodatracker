<?php

return [
    'batch_size' => (int) env('CONTENT_SYNC_BATCH_SIZE', 50),
    'max_workers' => (int) env('CONTENT_SYNC_MAX_WORKERS', 2),
    'cache_ttl' => (int) env('CONTENT_SYNC_CACHE_TTL', 300),
    'new_interval' => (int) env('CONTENT_SYNC_NEW_INTERVAL', 30),
    'week_interval' => (int) env('CONTENT_SYNC_WEEK_INTERVAL', 120),
    'month_interval' => (int) env('CONTENT_SYNC_MONTH_INTERVAL', 360),
    'old_interval' => (int) env('CONTENT_SYNC_OLD_INTERVAL', 1440),
    'job_timeout' => (int) env('CONTENT_SYNC_JOB_TIMEOUT', 150),
    'retry_after' => (int) env('CONTENT_SYNC_RETRY_AFTER', 180),
    'bulk_limit' => (int) env('CONTENT_SYNC_BULK_LIMIT', 50),
    'log_retention_days' => (int) env('CONTENT_SYNC_LOG_RETENTION_DAYS', 90),
    'on_one_server' => (bool) env('CONTENT_SYNC_ON_ONE_SERVER', false),
];
