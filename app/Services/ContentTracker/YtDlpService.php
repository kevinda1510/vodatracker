<?php

namespace App\Services\ContentTracker;

use JsonException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class YtDlpService
{
    public function __construct(private readonly ContentUrl $contentUrl) {}

    public function executablePath(): ?string
    {
        $configuredPath = trim((string) config('services.ytdlp.path', ''));

        if ($configuredPath === '') {
            return null;
        }

        if (is_file($configuredPath) && (DIRECTORY_SEPARATOR === '\\' || is_executable($configuredPath))) {
            return $configuredPath;
        }

        if (str_contains($configuredPath, DIRECTORY_SEPARATOR) || str_contains($configuredPath, '/')) {
            return null;
        }

        return (new ExecutableFinder)->find($configuredPath);
    }

    public function timeoutSeconds(): int
    {
        $timeout = config('services.ytdlp.timeout');

        if (! is_int($timeout) || $timeout < 1) {
            throw new YtDlpException('YTDLP_TIMEOUT must be a positive number of seconds.');
        }

        return $timeout;
    }

    /**
     * @return array<string, mixed>
     */
    public function extract(string $url): array
    {
        $url = $this->contentUrl->normalize($url)['url'];
        $executable = $this->executablePath();

        if ($executable === null) {
            throw new YtDlpException('yt-dlp could not be started; verify YTDLP_PATH.');
        }

        $timeout = $this->timeoutSeconds();
        $process = new Process([
            $executable,
            '--ignore-config',
            '--dump-single-json',
            '--skip-download',
            '--no-warnings',
            '--no-playlist',
            '--no-exec',
            '--socket-timeout',
            '15',
            '--',
            $url,
        ]);
        $process->setTimeout($timeout);

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            throw new YtDlpException('yt-dlp timed out.');
        } catch (ProcessStartFailedException) {
            throw new YtDlpException('yt-dlp could not be started; verify YTDLP_PATH.');
        }

        if (! $process->isSuccessful()) {
            throw new YtDlpException('yt-dlp could not extract this content.');
        }

        try {
            $data = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new YtDlpException('yt-dlp returned invalid JSON.');
        }

        if (! is_array($data) || array_is_list($data)) {
            throw new YtDlpException('yt-dlp returned an unexpected response.');
        }

        return $data;
    }
}
