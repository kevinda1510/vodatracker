<?php

namespace App\Console\Commands;

use App\Services\ContentTracker\YtDlpException;
use App\Services\ContentTracker\YtDlpService;
use Illuminate\Console\Command;
use JsonException;
use Symfony\Component\Process\Exception\ProcessStartFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class CheckYtDlp extends Command
{
    protected $signature = 'content:check-ytdlp';

    protected $description = 'Check yt-dlp configuration and metadata-only support';

    public function handle(YtDlpService $ytDlp): int
    {
        $this->newLine();
        $this->info('CONTENT TRACKER - YT-DLP CHECK');
        $this->newLine();

        $ready = true;
        $executable = $ytDlp->executablePath();
        $timeout = null;

        if ($executable === null) {
            $this->error('Executable: NOT FOUND');
            $this->line('Path: '.(string) config('services.ytdlp.path', '(empty)'));
            $this->line('Cause: The configured executable path does not resolve to a file.');
            $this->line('Solution: Set YTDLP_PATH to yt-dlp.exe or add yt-dlp to the PHP process PATH.');
            $ready = false;
        } else {
            $this->info('Executable: FOUND');
            $this->line('Path: '.$executable);
        }

        try {
            $timeout = $ytDlp->timeoutSeconds();
            $this->info('Configuration: VALID');
            $this->line('Timeout: '.$timeout.' seconds');
        } catch (YtDlpException $exception) {
            $this->error('Configuration: INVALID');
            $this->line('Cause: '.$exception->getMessage());
            $this->line('Solution: Set YTDLP_TIMEOUT to a positive number of seconds.');
            $ready = false;
        }

        $version = null;
        $versionTimedOut = false;
        if ($executable !== null && $timeout !== null) {
            try {
                $versionProcess = new Process([$executable, '--version']);
                $versionProcess->setTimeout($timeout);
                $versionProcess->run();

                if ($versionProcess->isSuccessful()) {
                    $version = trim($versionProcess->getOutput());
                }
            } catch (ProcessTimedOutException) {
                $versionTimedOut = true;
            } catch (ProcessStartFailedException) {
                $versionTimedOut = false;
            }

            if ($versionTimedOut) {
                $this->error('Version: FAILED (yt-dlp timed out)');
                $ready = false;
            }

            if ($version !== null && $version !== '') {
                $this->info('Version: '.$version);
            } elseif (! $versionTimedOut) {
                $this->error('Version: FAILED (yt-dlp could not be executed)');
                $this->line('Solution: Reinstall yt-dlp or verify the executable permissions.');
                $ready = false;
            }
        } else {
            $this->error('Version: NOT CHECKED');
            $ready = false;
        }

        $jsonSupport = false;
        if ($executable !== null && $timeout !== null) {
            $jsonSupport = $this->checkReadableJsonOutput($executable, $timeout);
        }

        if ($jsonSupport) {
            $this->info('JSON Support: AVAILABLE');
        } else {
            $this->error('JSON Support: UNAVAILABLE');
            $this->line('Solution: Verify the temporary directory is writable, then update yt-dlp and rerun this check.');
            $ready = false;
        }

        $this->newLine();
        if ($ready) {
            $this->info('Status: READY');

            return self::SUCCESS;
        }

        $this->error('Status: NOT READY');

        return self::FAILURE;
    }

    private function checkReadableJsonOutput(string $executable, int $timeout): bool
    {
        $fixturePath = tempnam(sys_get_temp_dir(), 'voda-ytdlp-check-');
        if ($fixturePath === false) {
            $this->line('Cause: Could not create a temporary metadata fixture.');

            return false;
        }

        $fixture = [
            'id' => 'voda-ytdlp-check',
            'title' => 'Local metadata fixture',
            'extractor' => 'generic',
            'webpage_url' => 'https://example.invalid/fixture',
            'formats' => [[
                'format_id' => 'metadata-only',
                'url' => 'https://example.invalid/video.mp4',
                'ext' => 'mp4',
                'protocol' => 'https',
                'vcodec' => 'avc1',
                'acodec' => 'none',
            ]],
        ];
        $available = false;
        $cause = 'yt-dlp did not return valid fixture JSON.';

        try {
            $written = file_put_contents($fixturePath, json_encode($fixture, JSON_THROW_ON_ERROR));
            if ($written === false) {
                $cause = 'Could not write the temporary metadata fixture.';
            } else {
                $process = new Process([
                    $executable,
                    '--ignore-config',
                    '--dump-single-json',
                    '--skip-download',
                    '--load-info-json',
                    $fixturePath,
                ]);
                $process->setTimeout($timeout);
                $process->run();

                if (! $process->isSuccessful()) {
                    $cause = 'yt-dlp could not process the local metadata fixture.';
                } else {
                    $metadata = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
                    $available = is_array($metadata)
                        && ! array_is_list($metadata)
                        && ($metadata['id'] ?? null) === 'voda-ytdlp-check';

                    if (! $available) {
                        $cause = 'yt-dlp output did not contain the expected JSON object.';
                    }
                }
            }
        } catch (JsonException) {
            $cause = 'The local metadata fixture could not be encoded or yt-dlp returned invalid JSON.';
        } catch (ProcessTimedOutException) {
            $cause = 'yt-dlp timed out while processing the local metadata fixture.';
        } catch (ProcessStartFailedException) {
            $cause = 'yt-dlp could not be started for the local metadata fixture.';
        } finally {
            if (is_file($fixturePath) && ! unlink($fixturePath)) {
                $available = false;
                $cause = 'Could not remove the temporary metadata fixture.';
            }
        }

        if (! $available) {
            $this->line('Cause: '.$cause);
        }

        return $available;
    }
}
