<?php

namespace App\Services\ContentTracker;

use Illuminate\Support\Str;

class MetricsNormalizer
{
    /**
     * @param  array<string, mixed>  $metadata
     * @return array{
     *     external_id: ?string,
     *     title: ?string,
     *     description: ?string,
     *     thumbnail_url: ?string,
     *     creator_name: ?string,
     *     published_at: ?string,
     *     metrics: array{views: ?int, likes: ?int, comments: ?int, shares: ?int, reposts: ?int, saves: ?int, engagement_rate: ?float}
     * }
     */
    public function normalize(array $metadata): array
    {
        $metrics = [
            'views' => $this->count($metadata['view_count'] ?? null),
            'likes' => $this->count($metadata['like_count'] ?? null),
            'comments' => $this->count($metadata['comment_count'] ?? null),
            'shares' => $this->count($metadata['share_count'] ?? null),
            'reposts' => $this->count($metadata['repost_count'] ?? null),
            'saves' => $this->firstCount($metadata, ['save_count', 'saved_count', 'bookmark_count']),
            'engagement_rate' => null,
        ];

        $metrics['engagement_rate'] = self::calculateEngagementRate($metrics);

        $thumbnail = $this->stringValue($metadata['thumbnail'] ?? null);
        if ($thumbnail !== null) {
            $thumbnailParts = parse_url($thumbnail);
            if (
                filter_var($thumbnail, FILTER_VALIDATE_URL) === false
                || ! is_array($thumbnailParts)
                || ! in_array(strtolower((string) ($thumbnailParts['scheme'] ?? '')), ['http', 'https'], true)
            ) {
                $thumbnail = null;
            }
        }

        return [
            'external_id' => $this->stringValue($metadata['id'] ?? null),
            'title' => $this->stringValue($metadata['title'] ?? null, 1000),
            'description' => $this->stringValue($metadata['description'] ?? null, 10000),
            'thumbnail_url' => $thumbnail,
            'creator_name' => $this->stringValue($metadata['uploader'] ?? null, 255),
            'published_at' => $this->publishedAt($metadata),
            'metrics' => $metrics,
        ];
    }

    /**
     * Engagement rate = ((likes + comments + shares) / views) * 100.
     *
     * Returns null when views is null/0 or any required interaction count is null.
     * Reposts are intentionally NOT treated as shares.
     *
     * @param  array{views: ?int, likes: ?int, comments: ?int, shares: ?int}  $metrics
     */
    public static function calculateEngagementRate(array $metrics): ?float
    {
        if (
            ($metrics['views'] ?? null) === null
            || $metrics['views'] <= 0
            || ($metrics['likes'] ?? null) === null
            || ($metrics['comments'] ?? null) === null
            || ($metrics['shares'] ?? null) === null
        ) {
            return null;
        }

        return round(
            (($metrics['likes'] + $metrics['comments'] + $metrics['shares']) / $metrics['views']) * 100,
            4,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  list<string>  $keys
     */
    private function firstCount(array $metadata, array $keys): ?int
    {
        foreach ($keys as $key) {
            $value = $this->count($metadata[$key] ?? null);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function count(mixed $value): ?int
    {
        if (! is_int($value) && (! is_string($value) || ! ctype_digit($value))) {
            return null;
        }

        $count = filter_var($value, FILTER_VALIDATE_INT);

        return $count !== false && $count >= 0 ? $count : null;
    }

    private function stringValue(mixed $value, int $limit = 2048): ?string
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, $limit, '');
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function publishedAt(array $metadata): ?string
    {
        $uploadDate = $metadata['upload_date'] ?? null;

        if (is_string($uploadDate) && preg_match('/^\d{8}$/', $uploadDate) === 1) {
            $date = \DateTimeImmutable::createFromFormat('!Ymd', $uploadDate);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        $timestamp = $metadata['timestamp'] ?? null;
        if ((is_int($timestamp) || (is_string($timestamp) && ctype_digit($timestamp))) && (int) $timestamp > 0) {
            return date('Y-m-d H:i:s', (int) $timestamp);
        }

        return null;
    }
}
