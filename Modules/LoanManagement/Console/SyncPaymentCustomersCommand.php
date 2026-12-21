<?php

namespace Modules\LoanManagement\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes every payment follow its contract: the payment's customer becomes the contract's customer,
 * and its saved customer name becomes that customer's current name (Khmer name first).
 */
class SyncPaymentCustomersCommand extends Command
{
    protected $signature = 'loan-management:sync-payment-customers
        {--dry-run : Show what would change without saving}
        {--loan= : Only this contract number, e.g. KY-251791}';

    protected $description = 'Set each payment\'s customer and customer name from its contract.';

    public function handle(): int
    {
        $db = DB::connection('mysql_loan');
        foreach (['loans', 'loan_payments', 'loan_customers'] as $table) {
            if (! Schema::connection('mysql_loan')->hasTable($table)) {
                $this->warn("Table {$table} is missing.");

                return self::SUCCESS;
            }
        }

        // The name the contract's customer goes by now; falls back to the contract's saved copy.
        $nameSql = "COALESCE(NULLIF(TRIM(c.khmer_name), ''), NULLIF(TRIM(c.name), ''), l.customer_name_snapshot)";

        $query = $db->table('loan_payments as p')
            ->join('loans as l', 'l.id', '=', 'p.loan_id')
            ->leftJoin('loan_customers as c', 'c.id', '=', 'l.customer_id')
            ->whereNull('p.deleted_at')
            ->where('l.customer_id', '>', 0)
            ->where(function ($q) use ($nameSql) {
                $q->whereColumn('p.customer_id', '<>', 'l.customer_id')
                    ->orWhereNull('p.customer_id')
                    ->orWhereRaw("NOT (p.customer_name_snapshot <=> {$nameSql})");
            });

        if ($loanNumber = trim((string) $this->option('loan'))) {
            $query->where('l.loan_number', $loanNumber);
        }

        $rows = (clone $query)->select([
            'p.id', 'l.loan_number', 'p.customer_id as old_customer_id', 'l.customer_id as new_customer_id',
            'p.customer_name_snapshot as old_name', $db->raw("{$nameSql} as new_name"),
        ])->orderBy('p.id')->get();

        if ($rows->isEmpty()) {
            $this->info('Every payment already matches its contract.');

            return self::SUCCESS;
        }

        $customerChanges = $rows->filter(fn ($r) => (int) $r->old_customer_id !== (int) $r->new_customer_id)->count();
        $this->line(sprintf(
            '%d payments on %d contracts differ from their contract (%d with a different customer, %d with only a different name).',
            $rows->count(), $rows->pluck('loan_number')->unique()->count(), $customerChanges, $rows->count() - $customerChanges
        ));
        $this->table(
            ['Payment', 'Contract', 'Customer now', 'Customer after', 'Name now', 'Name after'],
            $rows->take(30)->map(fn ($r) => [$r->id, $r->loan_number, $r->old_customer_id, $r->new_customer_id, $r->old_name, $r->new_name])->all()
        );
        if ($rows->count() > 30) {
            $this->line('... and '.($rows->count() - 30).' more.');
        }

        if ($this->option('dry-run')) {
            $this->comment('Dry run: nothing saved.');

            return self::SUCCESS;
        }

        $updated = 0;
        foreach ($rows->pluck('id')->chunk(500) as $ids) {
            $updated += $db->table('loan_payments as p')
                ->join('loans as l', 'l.id', '=', 'p.loan_id')
                ->leftJoin('loan_customers as c', 'c.id', '=', 'l.customer_id')
                ->whereIn('p.id', $ids->all())
                ->update([
                    'p.customer_id' => $db->raw('l.customer_id'),
                    'p.customer_name_snapshot' => $db->raw($nameSql),
                    'p.updated_at' => now(),
                ]);
        }

        $this->info("Updated {$updated} payments.");

        return self::SUCCESS;
    }
}
