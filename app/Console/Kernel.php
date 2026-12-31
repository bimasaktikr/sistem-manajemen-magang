<?php

namespace App\Console;

use App\Models\Setting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Schema;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        try {
            if (! Schema::hasTable('settings')) {
                return;
            }

            $enabled = Setting::where('key', 'db_backup_enabled')->value('value');
            if ($enabled === '0' || $enabled === 'false') {
                return;
            }

            $frequency = Setting::where('key', 'db_backup_frequency')->value('value') ?? 'monthly';
            if (! in_array($frequency, ['monthly', 'yearly'], true)) {
                $frequency = 'monthly';
            }

            $month = (int) (Setting::where('key', 'db_backup_month')->value('value') ?? 1);
            $month = max(1, min(12, $month));

            $day = (int) (Setting::where('key', 'db_backup_day')->value('value') ?? 1);
            $day = max(1, min(28, $day));

            $time = (string) (Setting::where('key', 'db_backup_time')->value('value') ?? '02:00');
            if (! preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
                $time = '02:00';
            }

            foreach (['backup:clean', 'backup:run --only-db --disable-notifications', 'backup:prune'] as $command) {
                $event = $schedule->command($command);
                if ($frequency === 'yearly') {
                    $event->yearlyOn($month, $day, $time);
                } else {
                    $event->monthlyOn($day, $time);
                }
                $event->timezone('Asia/Jakarta')->withoutOverlapping();
            }
        } catch (\Throwable $e) {
            // Skip schedule registration if database is unavailable during bootstrap/build
        }
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
