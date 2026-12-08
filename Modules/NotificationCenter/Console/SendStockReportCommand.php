<?php

namespace Modules\NotificationCenter\Console;

use Illuminate\Console\Command;
use Modules\NotificationCenter\Services\StockReportService;

class SendStockReportCommand extends Command
{
    protected $signature = 'notification-center:stock-report
        {--period=daily : daily|weekly}
        {--date= : yesterday|today|YYYY-MM-DD (last day covered by the report; default yesterday)}
        {--chat= : Send the full report only to this chat_id instead of the configured groups}
        {--business_id= : Business ID (used with --chat; default 1)}
        {--scheduled : Run from the scheduler: send only when the time set in Notification Center > Settings is reached}
        {--dry-run : Build the report and print the message without sending}
        {--with-pdf : With --dry-run, also generate the PDF and print its path}';

    protected $description = 'Send the per-branch stock report (purchases, sales, transfers, stock) to Telegram groups configured in Notification Center';

    public function handle(StockReportService $service): int
    {
        if ($this->option('scheduled')) {
            $status = $service->runScheduled();
            foreach ($status as $period => $text) {
                $this->info("$period: $text");
            }

            return self::SUCCESS;
        }

        $period = $this->option('period') === 'weekly' ? 'weekly' : 'daily';

        try {
            $result = $service->send($period, [
                'date' => $this->option('date'),
                'chat_id' => $this->option('chat'),
                'business_id' => $this->option('business_id') ? (int) $this->option('business_id') : null,
                'dry_run' => (bool) $this->option('dry-run'),
                'with_pdf' => (bool) $this->option('with-pdf'),
            ]);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('%s %s → %s | groups=%d sent=%d failed=%d',
            $result['period'], $result['start'], $result['end'], $result['groups'], $result['sent'], $result['failed']));

        foreach ($result['messages'] as $msg) {
            $this->line('--- chat '.$msg['chat_id'].($msg['pdf'] ? ' | pdf: '.$msg['pdf'] : ''));
            $this->line($msg['text']);
        }
        foreach ($result['errors'] as $err) {
            $this->error($err);
        }

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
