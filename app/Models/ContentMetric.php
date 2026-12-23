<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentMetric extends Model
{
    protected $fillable = [
        'content_id',
        'views',
        'likes',
        'comments',
        'shares',
        'reposts',
        'saves',
        'engagement_rate',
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
        ];
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }
}
