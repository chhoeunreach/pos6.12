<?php

namespace Modules\LoanManagement\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class UpgradeLoanFeaturesCommand extends Command
{
    protected $signature = 'loan-management:upgrade-features {--pretend : Show SQL without changing data}';

    protected $description = 'Install additive schema updates (quotations, penalties, reports, grades, mobile app push) on mysql_loan.';

    public function handle(): int
    {
        $files = [
            '2026_10_02_000001_create_loan_quotations_tables.php',
            '2026_10_04_000001_create_first_setup_reference_tables.php',
            '2026_10_07_000001_add_daily_penalty_rate_to_loans.php',
            '2026_10_29_000001_ensure_loan_ptp_fields.php',
            '2026_11_27_000003_create_loan_notifications_and_device_tokens_tables.php',
            '2026_12_03_000001_create_loan_device_sessions_table.php',
            '2026_12_09_000001_create_loan_report_telegram_tables.php',
            '2026_12_09_000002_create_loan_customer_grades_tables.php',
        ];
        // The folder is "Migrations" in git; Linux paths are case-sensitive.
        $dir = is_dir(module_path('LoanManagement', 'Database/Migrations')) ? 'Database/Migrations' : 'Database/migrations';
        $paths = array_map(fn ($file) => module_path('LoanManagement', $dir.'/'.$file), $files);
        $status = Artisan::call('migrate', [
            '--database' => 'mysql_loan', '--path' => $paths, '--realpath' => true,
            '--force' => true, '--pretend' => (bool) $this->option('pretend'),
        ]);
        $this->output->write(Artisan::output());

        return $status;
    }
}
