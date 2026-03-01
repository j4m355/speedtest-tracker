<?php

namespace App\Jobs\Fastcom;

use App\Enums\ResultStatus;
use App\Events\SpeedtestFailed;
use App\Events\SpeedtestRunning;
use App\Models\Result;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\SkipIfBatchCancelled;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

class RunSpeedtestJob implements ShouldQueue
{
    use Batchable, Queueable;

    /**
     * The number of seconds the job can run before timing out.
     *
     * @var int
     */
    public $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Result $result,
    ) {}

    /**
     * Get the middleware the job should pass through.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            new SkipIfBatchCancelled,
        ];
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->result->update([
            'status' => ResultStatus::Running,
        ]);

        SpeedtestRunning::dispatch($this->result);

        $command = ['fast', '--upload', '--json'];

        $process = new Process($command, null, array_merge(
            getenv() ?: [],
            ['PUPPETEER_EXECUTABLE_PATH' => '/usr/bin/chromium-browser']
        ));
        $process->setTimeout(120);

        try {
            $process->mustRun();
        } catch (ProcessFailedException $exception) {
            $this->result->update([
                'data->type' => 'log',
                'data->level' => 'error',
                'data->message' => 'An error occurred while running fast-cli: '.$exception->getMessage(),
                'status' => ResultStatus::Failed,
            ]);

            $this->batch()->cancel();

            SpeedtestFailed::dispatch($this->result);

            return;
        }

        $output = json_decode($process->getOutput(), true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($output)) {
            $this->result->update([
                'data->type' => 'log',
                'data->level' => 'error',
                'data->message' => 'Failed to parse fast-cli JSON output.',
                'status' => ResultStatus::Failed,
            ]);

            $this->batch()->cancel();

            SpeedtestFailed::dispatch($this->result);

            return;
        }

        // Convert Mbps to bytes/sec: 1 Mbps = 125,000 bytes/sec
        $downloadBytesPerSec = (int) (($output['downloadSpeed'] ?? 0) * 125000);
        $uploadBytesPerSec = (int) (($output['uploadSpeed'] ?? 0) * 125000);

        // Build Ookla-compatible data structure so all ResultDataAttributes accessors work
        $normalizedData = [
            'type' => 'result',
            'ping' => [
                'latency' => $output['latency'] ?? null,
                'jitter' => $output['bufferBloat'] ?? null,
                'low' => null,
                'high' => null,
            ],
            'download' => [
                'bandwidth' => $downloadBytesPerSec,
                'bytes' => $output['downloaded'] ?? null,
                'elapsed' => null,
                'latency' => [
                    'jitter' => null,
                    'high' => null,
                    'low' => null,
                    'iqm' => null,
                ],
            ],
            'upload' => [
                'bandwidth' => $uploadBytesPerSec,
                'bytes' => $output['uploaded'] ?? null,
                'elapsed' => null,
                'latency' => [
                    'jitter' => null,
                    'high' => null,
                    'low' => null,
                    'iqm' => null,
                ],
            ],
            'packetLoss' => null,
            'isp' => null,
            'interface' => [
                'externalIp' => $output['userIp'] ?? null,
            ],
            'server' => [
                'id' => null,
                'name' => 'Fast.com (Netflix)',
                'location' => $output['userLocation'] ?? null,
                'host' => 'fast.com',
                'port' => null,
                'ip' => null,
                'country' => null,
            ],
            'result' => [
                'url' => 'https://fast.com',
            ],
        ];

        $this->result->update([
            'ping' => $output['latency'] ?? null,
            'download' => $downloadBytesPerSec,
            'upload' => $uploadBytesPerSec,
            'download_bytes' => $output['downloaded'] ?? null,
            'upload_bytes' => $output['uploaded'] ?? null,
            'data' => $normalizedData,
        ]);
    }
}
