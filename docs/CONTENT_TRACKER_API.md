# VODA Content Tracker API

All endpoints return JSON. Except `POST /api/auth/token`, requests require a Sanctum session or `Authorization: Bearer <token>`. Create an account through the web registration page before issuing an API token. Validation errors use HTTP 422; unauthenticated requests return 401; missing or non-owned records return 404.

```http
POST /api/auth/token
Content-Type: application/json

{"email":"user@example.com","password":"...","name":"automation"}
```

The token response is returned only once:

```json
{"data":{"token_type":"Bearer","access_token":"1|..."}}
```

Revoke the current bearer token with `DELETE /api/auth/token`.

## Endpoints

| Method and path | Description |
|---|---|
| `POST /api/contents` | Add a public TikTok or Instagram URL and queue its initial sync. Body: `{"url":"https://..."}`. Returns 201 for new content or 200 for a duplicate in the same account. |
| `GET /api/contents` | Paginated account-owned contents. Filters: `platform`, `sync_status`, `is_active`, `date_from`, `date_to`, `per_page` (max 100). |
| `GET /api/contents/{id}` | Content detail and latest metrics. |
| `GET /api/contents/{id}/metrics` | Latest metric row; `metrics` is `null` until available. |
| `GET /api/contents/{id}/history` | Paginated metric snapshots; `per_page` max 100. |
| `POST /api/contents/{id}/sync` | Queue a manual sync (throttled `20/min`); returns 202. |
| `GET /api/content-sync/status` | Account-scoped counts, duration average, last sync and last error. |
| `GET /api/content-sync/logs` | Paginated account-owned logs; optional `status=succeeded\|failed`. |
| `POST /api/content-sync/bulk` | Queue multiple active owned items (throttled `10/min`). Body: `{"ids":[1,2]}`; maximum configured by `CONTENT_SYNC_BULK_LIMIT`; returns 202. |
| `GET /api/dashboard/analytics` | Cached totals (`null` when unavailable, never fabricated zeroes), 30-day views/engagement trends, top content and status counts. Optional filters: `platform`, `date_from`, `date_to`. |

Example:

```powershell
curl.exe -H "Authorization: Bearer YOUR_TOKEN" `
  -H "Accept: application/json" `
  "http://localhost:8000/api/contents?per_page=20"
```

Sync requests are asynchronous. A successful response means a job was queued, not that extraction completed. Check the content status or sync-log endpoints for the outcome. Missing platform metrics remain `null`; explicit `share_count` is used for shares, not `repost_count`.
