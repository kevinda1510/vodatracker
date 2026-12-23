<?php

namespace App\Services\ContentTracker;

use Illuminate\Validation\ValidationException;

class ContentUrl
{
    /**
     * @return array{platform: string, url: string, url_hash: string, external_id: ?string}
     */
    public function normalize(string $input): array
    {
        $input = trim($input);

        if ($input === '' || strlen($input) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $input)) {
            $this->invalid();
        }

        $parts = parse_url($input);
        if (! is_array($parts)) {
            $this->invalid();
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $port = $parts['port'] ?? null;

        if (
            ! in_array($scheme, ['http', 'https'], true)
            || $host === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || ($port !== null && ! in_array($port, [80, 443], true))
            || filter_var($host, FILTER_VALIDATE_IP) !== false
        ) {
            $this->invalid();
        }

        $platform = $this->platformForHost($host);

        if ($platform === null) {
            $this->invalid();
        }

        $path = $parts['path'] ?? '/';
        $path = $path === '' ? '/' : '/'.ltrim($path, '/');
        $path = rtrim($path, '/') ?: '/';
        $url = 'https://'.$host.$path;
        $externalId = $this->externalIdFromPath($platform, $path);

        return [
            'platform' => $platform,
            'url' => $url,
            'url_hash' => hash('sha256', $url),
            'external_id' => $externalId,
        ];
    }

    private function platformForHost(string $host): ?string
    {
        if (in_array($host, ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'], true)) {
            return 'tiktok';
        }

        if (in_array($host, ['instagram.com', 'www.instagram.com', 'm.instagram.com'], true)) {
            return 'instagram';
        }

        return null;
    }

    private function externalIdFromPath(string $platform, string $path): ?string
    {
        $pattern = $platform === 'tiktok'
            ? '~/(?:@[^/]+/video/|video/)(\d+)(?:/|$)~'
            : '~/(?:p|reel|reels|tv)/([A-Za-z0-9_-]+)(?:/|$)~';

        return preg_match($pattern, $path, $matches) === 1 ? $matches[1] : null;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages([
            'url' => 'Enter a public TikTok or Instagram content URL using HTTP or HTTPS.',
        ]);
    }
}
