<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ContentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform,
            'external_id' => $this->external_id,
            'url' => $this->content_url,
            'title' => $this->title,
            'description' => $this->description,
            'thumbnail_url' => $this->thumbnail_url,
            'creator_name' => $this->creator_name,
            'published_at' => $this->published_at,
            'is_active' => $this->is_active,
            'sync_status' => $this->sync_status,
            'sync_error' => $this->sync_error,
            'last_synced_at' => $this->last_synced_at,
            'next_sync_at' => $this->next_sync_at,
            'metrics' => $this->whenLoaded('metrics'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
