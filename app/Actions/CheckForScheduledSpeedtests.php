<?php

namespace App\Actions;

use Cron\CronExpression;
use Lorisleiva\Actions\Concerns\AsAction;

class CheckForScheduledSpeedtests
{
    use AsAction;

    public function handle(): void
    {
        $schedule = config('speedtest.schedule');

        if (blank($schedule) || $schedule === false) {
            return;
        }

        $action = self::resolveSpeedtestAction();

        $action::runIf(
            $this->isSpeedtestDue(schedule: $schedule),
            scheduled: true,
        );
    }

    /**
     * Resolve the speedtest action class based on the configured service.
     */
    private static function resolveSpeedtestAction(): string
    {
        return match (config('speedtest.service')) {
            'fastcom' => \App\Actions\Fastcom\RunSpeedtest::class,
            default => \App\Actions\Ookla\RunSpeedtest::class,
        };
    }

    /**
     * Assess if a speedtest is due to run based on the schedule.
     */
    private function isSpeedtestDue(string $schedule): bool
    {
        $cron = new CronExpression($schedule);

        return $cron->isDue(
            currentTime: now(),
            timeZone: config('app.display_timezone')
        );
    }
}
