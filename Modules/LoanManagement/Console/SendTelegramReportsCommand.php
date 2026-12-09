<?php

namespace Modules\LoanManagement\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Modules\LoanManagement\Services\Reports\LoanTelegramReportService;

/**
 * Sends the loan reports to Telegram groups when their time comes (run by the scheduler every 5 minutes),
 * or one report now with --type.
 */
class SendTelegramReportsCommand extends Command
{
    protected $signature = 'loan-management:telegram-reports
        {--type= : Send this report now: daily, weekly, monthly, yearly or closed_yearly}
        {--date= : With --type: the day (YYYY-MM-DD), month (YYYY-MM) or year (YYYY) to report}
        {--group= : With --type: only this group id}
        {--dry-run : Show what is due without sending}';

    protected $description = 'Send the loan reports (daily, weekly, monthly, yearly, closed accounts) to Telegram groups.';

    public function handle(LoanTelegramReportService $service): int
    {
        if (! $service->ready()) {
            $this->warn('Telegram report tables are missing: run php artisan migrate.');

            return self::SUCCESS;
        }

        $type = (string) $this->option('type');
        if ($type === '') {
            $done = $service->runDue(Carbon::now(), (bool) $this->option('dry-run'));
            foreach ($done as $r) {
                $this->line(sprintf('%s %s: groups %d, sent %d, failed %d', $r['type'], $r['key'], $r['groups'], $r['sent'], $r['failed']));
            }
            if (! $done) {
                $this->line('Nothing due.');
            }

            return self::SUCCESS;
        }

        if (! in_array($type, LoanTelegramReportService::TYPES, true)) {
            $this->error('Unknown --type. Use: '.implode(', ', LoanTelegramReportService::TYPES));

            return self::FAILURE;
        }
        try {
            $range = $service->manualRange($type, $this->option('date') ?: null);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $groups = array_filter($service->groups(), function ($g) use ($type) {
            if ($this->option('group')) {
                return (int) $g->id === (int) $this->option('group');
            }

            return (int) $g->is_active && in_array($type, $g->report_types, true);
        });
        if (! $groups) {
            $this->warn('No group receives this report.');

            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($groups as $group) {
            if ($this->option('dry-run')) {
                $this->line("Would send {$type} {$range['label']} to {$group->name}");
                continue;
            }
            $r = $service->sendToGroup($group, $type, $range, 'manual');
            $r['ok'] ? $this->info("Sent to {$group->name}") : $this->error("{$group->name}: {$r['error']}");
            $failed += $r['ok'] ? 0 : 1;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
