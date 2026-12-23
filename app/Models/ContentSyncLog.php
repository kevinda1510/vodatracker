<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentSyncLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'content_id',
        'status',
        'execution_time_ms',
        'error_message',
        'synced_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'execution_time_ms' => 'integer',
            'synced_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
