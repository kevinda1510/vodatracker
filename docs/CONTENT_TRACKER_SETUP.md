# VODA Content Tracker Setup

## Requirements

- PHP 8.3+, Composer and Laravel 13-compatible PHP extensions
- MySQL/MariaDB and a database created for this application
- Python 3 and yt-dlp available to the PHP process
- Node.js is not required for the static dashboard

## Configure

From the project directory:

```powershell
cd C:\laragon\www\vodatracker\proyek-temp
```

Copy `.env.example` to `.env` only if no `.env` exists. Set `APP_URL`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` for your local setup. Do not replace an existing `APP_KEY`; run `php artisan key:generate` only if it is empty.

Install yt-dlp with WinGet (or Python) and verify the executable:

```powershell
winget install yt-dlp.yt-dlp
py -m pip install --upgrade yt-dlp
yt-dlp --version
```

Use one installation method. If yt-dlp is installed by WinGet, find the actual path rather than assuming a Windows username or installation directory:

```powershell
(Get-Command yt-dlp.exe).Source
```

Set `YTDLP_PATH` to that full path if the PHP process cannot find yt-dlp through PATH. For example, a WinGet Links path can look like `C:\Users\<username>\AppData\Local\Microsoft\WinGet\Links\yt-dlp.exe`. `YTDLP_TIMEOUT` defaults to 120 seconds.

Run the configuration check after setting the values:

```powershell
php artisan config:clear
php artisan content:check-ytdlp
```

The check confirms that the executable can run, prints its version, validates the configured positive timeout and verifies the metadata-only JSON options. It does not fetch a content URL.

If the dashboard is served from a custom Laragon host (for example `voda-tracker.test`), include that host, with its port if any, in `SANCTUM_STATEFUL_DOMAINS`. Keep this list limited to the application's real frontend hosts.

Run the additive migrations; this does not drop existing tables or data:

```powershell
php artisan migrate
```

The default queue and cache drivers are database-backed, and the Laravel skeleton already includes their required tables. For Redis, configure the Redis connection and set `QUEUE_CONNECTION=redis` and/or `CACHE_STORE=redis`.

## Start processes

Use separate terminals:

```powershell
php artisan serve
```

```powershell
php artisan queue:work database --sleep=3 --tries=3 --timeout=150
```

```powershell
php artisan schedule:work
```

The scheduler runs `content:dispatch-sync` every minute and prunes old sync logs daily. On a multi-server deployment, set `CONTENT_SYNC_ON_ONE_SERVER=true` only when all scheduler instances share a lock-capable cache. Run no more than `CONTENT_SYNC_MAX_WORKERS` queue workers unless deliberately increasing platform load.

To enqueue due work once or clean old logs manually:

```powershell
php artisan content:dispatch-sync
php artisan content:prune-logs
```

## First use and testing

Open the application URL and register an account. Content and API keys are scoped to that account. The API token endpoint can issue a bearer token for an existing account.

```powershell
php artisan test
vendor/bin/pint --test
composer validate
```

Automated tests use local mocks/fixtures and do not require a public URL or internet access. To exercise a real extractor, use one public, supported URL that you are authorized to access; the command and service use `--skip-download` and do not save video files.

## Configuration

| Variable | Default | Purpose |
|---|---:|---|
| `YTDLP_PATH` | `yt-dlp` | Executable path |
| `YTDLP_TIMEOUT` | `120` | Extractor timeout, seconds |
| `QUEUE_CONNECTION` | `database` | Queue backend |
| `CONTENT_SYNC_BATCH_SIZE` | `50` | Maximum due jobs dispatched per scheduler run |
| `CONTENT_SYNC_MAX_WORKERS` | `2` | Recommended concurrent queue-worker count |
| `CONTENT_SYNC_CACHE_TTL` | `300` | Dashboard cache lifetime, seconds |
| `CONTENT_SYNC_NEW_INTERVAL` | `30` | Sync interval for content under 1 day, minutes |
| `CONTENT_SYNC_WEEK_INTERVAL` | `120` | Sync interval for content 1-7 days old, minutes |
| `CONTENT_SYNC_MONTH_INTERVAL` | `360` | Sync interval for content 8-30 days old, minutes |
| `CONTENT_SYNC_OLD_INTERVAL` | `1440` | Sync interval for content older than 30 days, minutes |
| `CONTENT_SYNC_JOB_TIMEOUT` | `150` | Queue job timeout, seconds |
| `CONTENT_SYNC_RETRY_AFTER` | `180` | Queue reservation timeout; keep higher than job timeout |
| `CONTENT_SYNC_BULK_LIMIT` | `50` | Maximum manual bulk request size |
| `CONTENT_SYNC_LOG_RETENTION_DAYS` | `90` | Sync-log retention; `<1` disables pruning |
| `CONTENT_SYNC_ON_ONE_SERVER` | `false` | Use a shared scheduler lock |

Never commit `.env`; credentials and `APP_KEY` belong only in the local environment or secret manager.

## Production MySQL user (least privilege)

Do not use the `root` account in production. Create a dedicated application user with minimum privileges scoped strictly to the application database:

```sql
CREATE DATABASE IF NOT EXISTS voda_tracker CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'voda_app'@'127.0.0.1' IDENTIFIED BY '<strong-random-password>';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP
  ON voda_tracker.* TO 'voda_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

For runtime-only processes (after migrations are run by a separate deploy user), omit `CREATE`, `ALTER`, `INDEX`, `REFERENCES`, and `DROP` so the application only has `SELECT, INSERT, UPDATE, DELETE`.

## Optional isolated MySQL integration test

To run `tests/Feature/MysqlIntegrationTest.php` without touching `voda_tracker`, create a separate test database (`voda_tracker_test`) and run:

```powershell
$env:RUN_MYSQL_TESTS="1"
$env:MYSQL_TEST_DATABASE="voda_tracker_test"
php artisan test tests/Feature/MysqlIntegrationTest.php
Remove-Item Env:RUN_MYSQL_TESTS, Env:MYSQL_TEST_DATABASE
```

## Troubleshooting

- **yt-dlp not found:** run `(Get-Command yt-dlp.exe).Source`, set `YTDLP_PATH` to the returned full path, run `php artisan config:clear`, then rerun `php artisan content:check-ytdlp`. Restart long-running queue workers after changing PATH or configuration.
- **Invalid timeout:** set `YTDLP_TIMEOUT` to a positive number of seconds and rerun the configuration check.
- **Extractor failure / no metrics:** check platform availability, URL support and yt-dlp version with `php artisan content:check-ytdlp`. The application intentionally omits raw extractor output and URLs from logs; the last valid metrics remain unchanged on failure. Retry with a public supported URL that does not require cookies or login.
- **Jobs remain pending:** ensure a queue worker is running and `QUEUE_CONNECTION` matches the worker connection.
- **Automatic sync is idle:** ensure `schedule:work` is running locally, or configure the host scheduler to run `php artisan schedule:run` every minute.
- **Dashboard API returns 401 on a custom host:** add that exact host to `SANCTUM_STATEFUL_DOMAINS`, clear cached config with `php artisan config:clear`, then sign in again.
- **Database migration fails:** verify MySQL is running and the configured database/user has migration privileges. Do not use `migrate:fresh` on a database with user data.
