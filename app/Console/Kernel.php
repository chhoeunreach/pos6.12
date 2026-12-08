<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $env = config('app.env');
        $email = config('mail.username');

        // Backups run in every non-demo environment. They used to live inside
        // the `$env === 'live'` block below, but APP_ENV=production on this
        // server, so `backup:clean`/`backup:run` NEVER executed -- no
        // scheduled backup has ever run here. Pulled out so this can't be
        // silently disabled by an environment-string mismatch again.
        if ($env !== 'demo') {
            //Scheduling backup, specify the time when the backup will get cleaned & time when it will run.
            $schedule->command('backup:clean')->daily()->at('01:00')->timezone('Asia/Phnom_Penh');
            $schedule->command('backup:run')->daily()->at('01:30')->timezone('Asia/Phnom_Penh');
        }

        if ($env === 'live') {
            //Schedule to create recurring invoices
            $schedule->command('pos:generateSubscriptionInvoices')->dailyAt('23:30');
            $schedule->command('pos:updateRewardPoints')->dailyAt('23:45');

            $schedule->command('pos:autoSendPaymentReminder')->dailyAt('8:00');

            $schedule->command('pos:generateRecurringExpense')->dailyAt('02:00');

            //Pre-compute stock values for today's reports (warms cache + DB snapshot)
            $schedule->command('pos:recalculate-stock-values')->dailyAt('03:00');

            // NOTE: loan-management:collection-automation is intentionally NOT
            // scheduled here -- it is registered unconditionally below so it
            // runs regardless of environment. Scheduling it in both places
            // would fire it twice at 02:30.

        }

        //Keep LoanManagement collection workflow statuses fresh regardless of environment
        $schedule->command('loan-management:collection-automation')->dailyAt('02:30');

        // POS database backup to Telegram (staggered per app).
        $schedule->command('backup:database-telegram')
            ->cron('0 2,9,14,17,21 * * *')
            ->timezone('Asia/Phnom_Penh')
            ->withoutOverlapping()
            ->onFailure(function () {
                $chat = trim((string) config('telegram.error_chat_id', ''));
                if ($chat === '') {
                    \Illuminate\Support\Facades\Log::warning('backup failure alert skipped: TELEGRAM_ERROR_CHAT_ID not set.');

                    return;
                }
                try {
                    $label = strtoupper((string) config('telegram.backup_label', 'product'));
                    (new \App\Services\TelegramBotService())->sendMessageToChat(
                        $chat,
                        '\u26a0\ufe0f '.$label.' database backup FAILED on '.gethostname().' at '.now()->format('Y-m-d H:i:s').' (see storage/logs/laravel.log)'
                    );
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('backup failure alert could not be sent: '.$e->getMessage());
                }
            });

        // Health check: alert if the newest local archive is older than 26 hours.
        $schedule->call(function () {
            $disk = (string) config('backup.backup.destination.disks.0', 'backups');
            $dir = (string) config('backup.backup.name', 'UltimatePOS');
            $storage = \Illuminate\Support\Facades\Storage::disk($disk);
            $newest = collect($storage->files($dir))
                ->filter(fn ($f) => str_ends_with($f, '.zip'))
                ->sortByDesc(fn ($f) => $storage->lastModified($f))
                ->first();
            $ageHours = $newest ? (now()->timestamp - $storage->lastModified($newest)) / 3600 : null;
            if ($ageHours !== null && $ageHours <= 26) {
                return;
            }
            $chat = trim((string) config('telegram.error_chat_id', ''));
            if ($chat === '') {
                \Illuminate\Support\Facades\Log::warning('backup health check: stale or missing archive, no TELEGRAM_ERROR_CHAT_ID set.');

                return;
            }
            $label = strtoupper((string) config('telegram.backup_label', 'product'));
            $msg = $newest === null
                ? '\u26a0\ufe0f '.$label.' backup health: no archive found on disk '.$disk.'.'
                : sprintf('\u26a0\ufe0f %s backup health: newest archive is %.1f hours old (%s).', $label, $ageHours, $newest);
            try {
                (new \App\Services\TelegramBotService())->sendMessageToChat($chat, $msg);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('backup health alert could not be sent: '.$e->getMessage());
            }
        })->dailyAt('22:45')->timezone('Asia/Phnom_Penh')->name('backup-health-check');

        // Daily Local Cashier Branch Income & Expenses PDF to Telegram group at 08:00 AM
        $schedule->command('local-cashier-report:send-telegram-pdf')
            ->dailyAt('08:00')
            ->withoutOverlapping();

        // Stock report (daily / weekly) to Telegram groups.
        // Times and on/off are set in Notification Center > Settings; this only checks every minute.
        $schedule->command('notification-center:stock-report --scheduled')
            ->everyMinute()
            ->withoutOverlapping(30);

        if ($env === 'demo') {
            //IMPORTANT NOTE: This command will delete all business details and create dummy business, run only in demo server.
            $schedule->command('pos:dummyBusiness')
                    ->cron('0 */3 * * *')
                    //->everyThirtyMinutes()
                    ->emailOutputTo($email);
        }
    }

    /**
     * Register the Closure based commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
