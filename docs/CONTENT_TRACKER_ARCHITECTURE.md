# VODA Content Tracker Architecture

## Overview

The application is a Laravel 13 monolith with a Blade dashboard and a JSON REST API. Public TikTok and Instagram URLs are validated before storage and again before invoking yt-dlp. yt-dlp runs as a queued process; dashboard/API requests never invoke it directly.

```text
Browser / API client
    -> Sanctum authentication and per-user content scope
    -> Laravel API controllers
    -> database (content, latest metrics, history, sync logs)

Laravel Scheduler
    -> content:dispatch-sync (bounded dispatch only)
    -> database queue
    -> SyncContentMetrics
    -> ContentUrl -> YtDlpService -> MetricsNormalizer -> MetricsUpdater
```

## Data model

- `contents`: owner, platform, normalized public URL, identity hash, metadata, active state and sync schedule/status. Per-user/platform external IDs and normalized URLs are unique.
- `content_metrics`: one current metric row per content, with nullable unsigned counters.
- `content_metric_histories`: snapshots only when at least one available counter changes; history is retained indefinitely by default.
- `content_sync_logs`: successful and terminal failed job attempts, execution duration and a sanitized error.
- `personal_access_tokens`: Sanctum bearer tokens.

All content tables cascade when their owning user/content is deleted. The `contents.user_id` scope prevents one account from reading or syncing another account's records. The starter project had no role system, so authorization is ownership-based rather than role-based.

## Synchronization behavior

The scheduler selects active rows due at the current time, ordered by next sync, and dispatches no more than `CONTENT_SYNC_BATCH_SIZE` jobs. `ShouldBeUnique` and `WithoutOverlapping` reduce duplicate queue work. Worker retries use a 60/300 second backoff; the job timeout is configured below the queue `retry_after`.

The next interval is selected from the content's published age: 30 minutes (<1 day), 2 hours (<7 days), 6 hours (<30 days), and 24 hours (older). Missing publish dates use the newest interval. Per-metric null values are preserved rather than replacing stored values. `repost_count` is stored in the dedicated nullable `reposts` column and is deliberately not treated as `share_count` (`shares`).

Engagement rate is computed consistently in `MetricsNormalizer::calculateEngagementRate()` using:

```text
engagement_rate = ((likes + comments + shares) / views) * 100
```

It is stored as `null` whenever `views` is `null` or `0`, or any of `likes`, `comments`, or `shares` is `null`.

The updater locks the content row and writes the current metrics and history in one transaction. Repeating the same payload does not create another history snapshot.

## Security and limits

- Supported URL hosts are restricted to known TikTok and Instagram hostnames; IP literals, localhost, credentials, non-standard ports and unrelated subdomains are rejected.
- Symfony Process receives separate arguments, never a shell-built URL. `--ignore-config`, `--dump-single-json`, `--skip-download`, `--no-warnings`, `--no-playlist`, and `--no-exec` prevent local yt-dlp settings, video downloads, arbitrary exec hooks, or cookie-based private access from being used.
- The dashboard uses a session; API endpoints require Sanctum session or bearer-token authentication.
- Error logs omit raw yt-dlp output and input URLs. The extractor may still be constrained by platform availability, rate limits and yt-dlp extractor support.
- Only metadata the platform exposes is stored. Missing statistics remain `null`, not fabricated zeroes.

## yt-dlp runtime

`YTDLP_PATH` and `YTDLP_TIMEOUT` are loaded into `services.ytdlp` Laravel configuration; runtime code does not read `.env` directly. An absolute executable path is checked as a file before PATH lookup, including Windows WinGet Links. Run `php artisan content:check-ytdlp` to verify executable resolution, process startup, version, timeout configuration, and the metadata-only JSON options without making a network request.

The database queue dispatches synchronization work to `SyncContentMetrics`; run `php artisan queue:work database --sleep=3 --tries=3 --timeout=150` and `php artisan schedule:work` in separate processes for local development. The scheduled dispatcher only queues active content whose `next_sync_at` is due.

## Monitoring and cleanup

`/api/content-sync/status` reports account-scoped status counts, success/failure counts, average duration and recent error. `/api/content-sync/logs` is paginated. `content:prune-logs` removes logs older than the configured retention period; a value below one disables cleanup. Metric history has no automatic retention policy.

Dashboard analytics are cached per account for `CONTENT_SYNC_CACHE_TTL` seconds and invalidated when metrics change or sync is requested.
