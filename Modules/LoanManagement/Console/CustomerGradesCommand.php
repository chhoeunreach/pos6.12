<?php

namespace Modules\LoanManagement\Console;

use Illuminate\Console\Command;
use Modules\LoanManagement\Services\Reports\LoanCustomerGradeService;

/** Grades every loan customer (A good, B medium, C risk, D bad, N new) from their payment history. Runs nightly. */
class CustomerGradesCommand extends Command
{
    protected $signature = 'loan-management:customer-grades {--dry-run : Show the result without saving}';

    protected $description = 'Grade loan customers A/B/C/D/N from their payment history.';

    public function handle(LoanCustomerGradeService $grades): int
    {
        if (! $grades->ready() && ! $this->option('dry-run')) {
            $this->warn('Grade tables are missing: run php artisan loan-management:upgrade-features');

            return self::SUCCESS;
        }
        $t = microtime(true);
        $rows = $grades->compute();
        $count = array_count_values(array_column($rows, 'grade'));
        $this->table(['Grade', 'Customers'], array_map(fn ($g) => [$g.' '.LoanCustomerGradeService::label($g, false), $count[$g] ?? 0], LoanCustomerGradeService::GRADES));
        $this->line(sprintf('%d customers graded in %.1fs', count($rows), microtime(true) - $t));

        if (! $this->option('dry-run')) {
            $r = $grades->save($rows);
            $this->info("Saved {$r['saved']}, grade changed {$r['changed']}, removed {$r['removed']}.");
        }

        return self::SUCCESS;
    }
}
