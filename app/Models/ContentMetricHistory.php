<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentMetricHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'content_id',
        'views',
        'likes',
        'comments',
        'shares',
        'reposts',
        'saves',
        'engagement_rate',
        'recorded_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'views' => 'integer',
            'likes' => 'integer',
            'comments' => 'integer',
            'shares' => 'integer',
            'reposts' => 'integer',
            'saves' => 'integer',
            'engagement_rate' => 'decimal:4',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
