<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Dashboard · VODA Content Tracker</title>
    <link rel="stylesheet" href="{{ asset('css/content-tracker.css') }}">
</head>
<body>
<main class="dashboard">
    <header class="topbar">
        <div><h1>VODA Content Tracker</h1><p>Signed in as {{ auth()->user()->name }}</p></div>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="secondary">Sign out</button></form>
    </header>

    <div id="notice" class="notice" hidden></div>

    <section class="panel filters-panel" aria-label="Dashboard filters">
        <form id="filter-form" class="filters-form">
            <label>
                Platform
                <select id="filter-platform" name="platform">
                    <option value="">All platforms</option>
                    <option value="tiktok">TikTok</option>
                    <option value="instagram">Instagram</option>
                </select>
            </label>
            <label>
                From date
                <input id="filter-date-from" name="date_from" type="date">
            </label>
            <label>
                To date
                <input id="filter-date-to" name="date_to" type="date">
            </label>
            <div class="filter-actions">
                <button type="submit" id="apply-filters">Apply filters</button>
                <button type="button" id="reset-filters" class="secondary">Reset</button>
            </div>
        </form>
    </section>

    <section class="summary-grid" id="summary" aria-live="polite">
        <article><span>Content</span><strong id="total_contents">—</strong></article>
        <article><span>Views</span><strong id="total_views">—</strong></article>
        <article><span>Likes</span><strong id="total_likes">—</strong></article>
        <article><span>Comments</span><strong id="total_comments">—</strong></article>
        <article><span>Shares</span><strong id="total_shares">—</strong></article>
        <article><span>Reposts</span><strong id="total_reposts">—</strong></article>
        <article><span>Avg. engagement</span><strong id="average_engagement_rate">—</strong></article>
    </section>

    <section class="panel">
        <div class="section-heading">
            <div><h2>Your content</h2><p id="freshness">Loading latest saved metrics…</p></div>
            <div class="filter-actions">
                <button id="reload-view" class="secondary" type="button">Refresh view</button>
                <button id="refresh-all" class="secondary" type="button">Sync selected</button>
            </div>
        </div>
        <form id="add-content" class="add-form">
            <label for="content-url">TikTok or Instagram URL
                <input id="content-url" name="url" type="url" placeholder="https://www.tiktok.com/@creator/video/..." required>
            </label>
            <button id="add-content-submit" type="submit">Add content</button>
        </form>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th></th>
                        <th>Content</th>
                        <th>Platform</th>
                        <th>Views</th>
                        <th>Likes</th>
                        <th>Comments</th>
                        <th>Last sync</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="contents"><tr><td colspan="9" class="muted">Loading…</td></tr></tbody>
            </table>
        </div>
        <div class="pagination-bar">
            <span id="pagination-info" class="muted"></span>
            <button id="load-more" class="secondary" type="button" hidden>Load more</button>
        </div>
    </section>

    <section class="panel">
        <h2>Recent sync activity</h2>
        <div id="sync-status" class="status-grid"><p class="muted">Loading…</p></div>
    </section>

    <section class="panel chart-area">
        <div class="chart-box">
            <h2>Performance trends · 30 days</h2>
            <h3>Daily views</h3>
            <canvas id="views-chart" aria-label="Daily views over the last 30 days"></canvas>
            <h3>Average engagement rate</h3>
            <canvas id="engagement-chart" aria-label="Daily engagement rate over the last 30 days"></canvas>
        </div>
        <div class="chart-box">
            <h2>Top content</h2>
            <ol id="top-contents"><li class="muted">Loading…</li></ol>
        </div>
    </section>
</main>
<script>
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    const notice = document.getElementById('notice');
    const contentBody = document.getElementById('contents');
    const paginationInfo = document.getElementById('pagination-info');
    const loadMoreBtn = document.getElementById('load-more');
    const addSubmitBtn = document.getElementById('add-content-submit');
    const refreshAllBtn = document.getElementById('refresh-all');
    let nextPage = null;
    let firstPage = true;
    let loadedCount = 0;
    let totalCount = 0;
    let pollTimer = null;

    const statusLabels = {
        pending: 'Pending (Menunggu)',
        running: 'Running (Diproses)',
        succeeded: 'Succeeded (Berhasil)',
        failed: 'Failed (Gagal)',
    };

    function statusLabel(status) {
        return statusLabels[status] || status;
    }

    function schedulePoll(hasActiveSync) {
        if (pollTimer) {
            window.clearTimeout(pollTimer);
        }
        const delay = hasActiveSync ? 5000 : 60000;
        pollTimer = window.setTimeout(async () => {
            try {
                await refreshDashboard();
            } catch (error) {
                showNotice(error.message, true);
                schedulePoll(false);
            }
        }, delay);
    }

    async function api(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
                ...(options.headers || {})
            }
        });
        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(payload.message || Object.values(payload.errors || {}).flat()[0] || 'Request failed.');
        }
        return payload;
    }

    function showNotice(message, isError = false) {
        notice.textContent = message;
        notice.className = `notice${isError ? ' error' : ''}`;
        notice.hidden = false;
        if (!isError) window.setTimeout(() => { notice.hidden = true; }, 5000);
    }

    function number(value) {
        return value === null || value === undefined ? '—' : Number(value).toLocaleString();
    }

    function percent(value) {
        return value === null || value === undefined ? '—' : `${Number(value).toFixed(2)}%`;
    }

    function formatDate(value) {
        if (!value) return 'Never';
        const parsed = new Date(value);
        return Number.isNaN(parsed.getTime()) ? '—' : parsed.toLocaleString();
    }

    function currentFilterParams() {
        const params = new URLSearchParams();
        const platform = document.getElementById('filter-platform').value;
        const dateFrom = document.getElementById('filter-date-from').value;
        const dateTo = document.getElementById('filter-date-to').value;
        if (platform) params.set('platform', platform);
        if (dateFrom) params.set('date_from', dateFrom);
        if (dateTo) params.set('date_to', dateTo);
        return params;
    }

    function appendQuery(basePath, params) {
        const query = params.toString();
        return query ? `${basePath}?${query}` : basePath;
    }

    async function loadAnalytics() {
        const { data } = await api(appendQuery('/api/dashboard/analytics', currentFilterParams()));
        ['total_contents', 'total_views', 'total_likes', 'total_comments', 'total_shares', 'total_reposts'].forEach((key) => {
            document.getElementById(key).textContent = number(data[key]);
        });
        document.getElementById('average_engagement_rate').textContent = percent(data.average_engagement_rate);
        document.getElementById('freshness').textContent = data.last_synced_at
            ? `Metrics last refreshed ${formatDate(data.last_synced_at)}`
            : 'No metrics have been synchronized yet.';

        const status = document.getElementById('sync-status');
        status.replaceChildren();
        const entries = Object.entries(data.sync_status || {});
        if (entries.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'muted';
            empty.textContent = 'No sync activity yet.';
            status.append(empty);
        } else {
            entries.forEach(([name, count]) => {
                const item = document.createElement('article');
                const label = document.createElement('span');
                label.textContent = statusLabel(name);
                const total = document.createElement('strong');
                total.textContent = number(count);
                item.append(label, total);
                status.append(item);
            });
            const hasActive = (data.sync_status?.pending || 0) > 0 || (data.sync_status?.running || 0) > 0;
            const monitoring = document.createElement('p');
            monitoring.className = 'monitoring-line';
            const avgTime = data.average_execution_time_ms === null || data.average_execution_time_ms === undefined
                ? '—'
                : `${number(data.average_execution_time_ms)} ms`;
            const hint = hasActive
                ? ' · Sync in queue — ensure queue worker is running (auto-refreshing every 5s).'
                : '';
            monitoring.textContent = `Average sync: ${avgTime} · Failed jobs: ${number(data.failed_jobs)} · ${data.last_error ? `Last error: ${data.last_error}` : 'No recent sync errors.'}${hint}`;
            status.append(monitoring);
            schedulePoll(hasActive);
        }

        drawLineChart(
            document.getElementById('views-chart'),
            (data.views_trend || []).filter((row) => row.views !== null && row.views !== undefined).map((row) => Number(row.views)),
            '#4f46e5',
            'Daily views appear after the first sync.'
        );
        drawLineChart(
            document.getElementById('engagement-chart'),
            (data.engagement_trend || []).filter((row) => row.engagement_rate !== null && row.engagement_rate !== undefined).map((row) => Number(row.engagement_rate)),
            '#0f9f75',
            'Engagement rate appears when views, likes, comments, and shares are available.'
        );

        const topContents = document.getElementById('top-contents');
        topContents.replaceChildren();
        const topRows = data.top_contents || [];
        if (topRows.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'muted';
            empty.textContent = 'No tracked content yet.';
            topContents.append(empty);
        } else {
            topRows.forEach((content) => {
                const item = document.createElement('li');
                item.textContent = `${content.title || content.url} — ${number(content.views)} views, ${percent(content.engagement_rate)} engagement`;
                topContents.append(item);
            });
        }
    }

    function drawLineChart(canvas, values, color, emptyLabel) {
        const context = canvas.getContext('2d');
        const width = canvas.clientWidth || 600;
        const height = 190;
        const ratio = window.devicePixelRatio || 1;
        canvas.width = width * ratio;
        canvas.height = height * ratio;
        context.scale(ratio, ratio);
        context.clearRect(0, 0, width, height);
        if (values.length === 0) {
            context.fillStyle = '#667085';
            context.font = '13px sans-serif';
            context.fillText(emptyLabel, 8, 24);
            return;
        }
        const max = Math.max(...values, 1);
        const padding = 14;
        context.strokeStyle = color;
        context.lineWidth = 2;
        context.beginPath();
        values.forEach((value, index) => {
            const x = padding + (index * (width - padding * 2)) / Math.max(1, values.length - 1);
            const y = height - padding - (value / max) * (height - padding * 2);
            if (index === 0) context.moveTo(x, y); else context.lineTo(x, y);
        });
        context.stroke();
    }

    async function loadContents(url = null) {
        const targetUrl = url || appendQuery('/api/contents', currentFilterParams());
        if (firstPage) {
            contentBody.innerHTML = '<tr><td colspan="9" class="muted">Loading content…</td></tr>';
            loadedCount = 0;
        } else {
            loadMoreBtn.disabled = true;
            loadMoreBtn.textContent = 'Loading…';
        }

        try {
            const { data, links, meta } = await api(targetUrl);
            if (firstPage) contentBody.replaceChildren();
            totalCount = meta?.total ?? data.length;
            loadedCount += data.length;

            data.forEach((content) => {
                const row = document.createElement('tr');
                const title = content.title || content.url;
                const errorHtml = content.sync_error
                    ? `<div class="sync-error-text" title="${escapeHtml(content.sync_error)}">${escapeHtml(content.sync_error)}</div>`
                    : '';
                row.innerHTML = `
                    <td><input type="checkbox" class="select-content" value="${content.id}" aria-label="Select content ${content.id}"></td>
                    <td>
                        <a href="${escapeHtml(content.url)}" target="_blank" rel="noopener noreferrer">${escapeHtml(title)}</a>
                        ${errorHtml}
                    </td>
                    <td class="capitalize">${escapeHtml(content.platform)}</td>
                    <td>${number(content.metrics?.views)}</td>
                    <td>${number(content.metrics?.likes)}</td>
                    <td>${number(content.metrics?.comments)}</td>
                    <td class="nowrap">${escapeHtml(formatDate(content.last_synced_at))}</td>
                    <td><span class="badge ${escapeHtml(content.sync_status)}">${escapeHtml(statusLabel(content.sync_status))}</span></td>
                    <td><button type="button" class="sync-one secondary" data-id="${content.id}">Sync now</button></td>`;
                contentBody.append(row);
            });

            if (firstPage && data.length === 0) {
                contentBody.innerHTML = '<tr><td colspan="9" class="muted">No content matches the current filters yet.</td></tr>';
            }

            paginationInfo.textContent = totalCount > 0 ? `Showing ${loadedCount} of ${totalCount}` : '';
            nextPage = links?.next || null;
            loadMoreBtn.hidden = !nextPage;
            firstPage = false;
        } catch (error) {
            if (firstPage) {
                contentBody.innerHTML = `<tr><td colspan="9" class="error-text">${escapeHtml(error.message)}</td></tr>`;
            }
            throw error;
        } finally {
            loadMoreBtn.disabled = false;
            loadMoreBtn.textContent = 'Load more';
        }
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, (char) => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        })[char]);
    }

    async function refreshDashboard() {
        firstPage = true;
        await Promise.all([loadAnalytics(), loadContents()]);
    }

    document.getElementById('filter-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            await refreshDashboard();
        } catch (error) {
            showNotice(error.message, true);
        }
    });

    document.getElementById('reset-filters').addEventListener('click', async () => {
        document.getElementById('filter-platform').value = '';
        document.getElementById('filter-date-from').value = '';
        document.getElementById('filter-date-to').value = '';
        try {
            await refreshDashboard();
        } catch (error) {
            showNotice(error.message, true);
        }
    });

    document.getElementById('add-content').addEventListener('submit', async (event) => {
        event.preventDefault();
        addSubmitBtn.disabled = true;
        addSubmitBtn.textContent = 'Adding…';
        try {
            await api('/api/contents', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ url: document.getElementById('content-url').value })
            });
            event.target.reset();
            await refreshDashboard();
            showNotice('Content added; its sync has been queued.');
        } catch (error) {
            showNotice(error.message, true);
        } finally {
            addSubmitBtn.disabled = false;
            addSubmitBtn.textContent = 'Add content';
        }
    });

    refreshAllBtn.addEventListener('click', async () => {
        const ids = [...document.querySelectorAll('.select-content:checked')].map((item) => Number(item.value));
        if (ids.length === 0) {
            showNotice('Select at least one content item first.', true);
            return;
        }
        refreshAllBtn.disabled = true;
        refreshAllBtn.textContent = 'Queueing…';
        try {
            const { data } = await api('/api/content-sync/bulk', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ ids })
            });
            showNotice(`${data.queued} sync job(s) queued.`);
            await refreshDashboard();
        } catch (error) {
            showNotice(error.message, true);
        } finally {
            refreshAllBtn.disabled = false;
            refreshAllBtn.textContent = 'Sync selected';
        }
    });

    contentBody.addEventListener('click', async (event) => {
        const button = event.target.closest('.sync-one');
        if (!button) return;
        button.disabled = true;
        button.textContent = 'Queueing…';
        try {
            await api(`/api/contents/${button.dataset.id}/sync`, { method: 'POST' });
            showNotice('Sync job queued.');
            firstPage = true;
            await Promise.all([loadContents(), loadAnalytics()]);
        } catch (error) {
            showNotice(error.message, true);
            button.disabled = false;
            button.textContent = 'Sync now';
        }
    });

    loadMoreBtn.addEventListener('click', async () => {
        if (nextPage) {
            try {
                await loadContents(nextPage);
            } catch (error) {
                showNotice(error.message, true);
            }
        }
    });

    document.getElementById('reload-view').addEventListener('click', async () => {
        try {
            await refreshDashboard();
        } catch (error) {
            showNotice(error.message, true);
        }
    });

    refreshDashboard().catch((error) => showNotice(error.message, true));
</script>
</body>
</html>
