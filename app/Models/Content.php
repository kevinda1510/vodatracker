<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Content extends Model
{
    protected $fillable = [
        'user_id',
        'platform',
        'external_id',
        'content_url',
        'url_hash',
        'title',
        'description',
        'thumbnail_url',
        'creator_name',
        'published_at',
        'is_active',
        'last_synced_at',
        'next_sync_at',
        'sync_status',
        'sync_error',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'next_sync_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function metrics(): HasOne
    {
        return $this->hasOne(ContentMetric::class);
    }

    public function metricHistories(): HasMany
    {
        return $this->hasMany(ContentMetricHistory::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(ContentSyncLog::class);
    }
}
