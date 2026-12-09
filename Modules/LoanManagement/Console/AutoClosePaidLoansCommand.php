<?php

namespace Modules\LoanManagement\Console;

use Illuminate\Console\Command;
use Modules\LoanManagement\Services\Reports\LoanAutoCloseService;

/** Closes open loans whose repayments already cover every installment. Runs nightly. */
class AutoClosePaidLoansCommand extends Command
{
    protected $signature = 'loan-management:auto-close-paid
        {--dry-run : List the loans without changing them}
        {--list : Print every loan}';

    protected $description = 'Close loans that are fully repaid but still open.';

    public function handle(LoanAutoCloseService $service): int
    {
        $dry = (bool) $this->option('dry-run');
        $r = $service->run($dry);
        if ($this->option('list') || $dry) {
            $rows = array_map(fn ($l) => [$l->loan_id, $l->loan_number, $l->customer, $l->branch_id, $l->status, $l->source_type, number_format((float) $l->due_total, 2), number_format((float) $l->repaid, 2), $l->unpaid_rows, $l->last_paid], $r['loans']);
            $this->table(['ID', 'Loan', 'Customer', 'Branch', 'Status', 'Source', 'Installments', 'Repaid', 'Unpaid rows', 'Last paid'], $this->option('list') ? $rows : array_slice($rows, 0, 15));
        }
        $dry
            ? $this->info("Dry run: {$r['count']} loans would be closed. Nothing changed.")
            : $this->info("Closed {$r['closed']} of {$r['count']} fully repaid loans.");

        return self::SUCCESS;
    }
}
