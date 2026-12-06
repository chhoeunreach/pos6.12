<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_loan';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasTable('loan_payments')) {
            if (Schema::connection($this->connection)->hasColumn('loan_payments', 'channel')) {
                DB::connection($this->connection)->statement("ALTER TABLE `loan_payments` MODIFY `channel` VARCHAR(191) NOT NULL DEFAULT 'cash'");
            }

            Schema::connection($this->connection)->table('loan_payments', function (Blueprint $table) {
                if (! Schema::connection($this->connection)->hasColumn('loan_payments', 'fee_amount')) {
                    $table->decimal('fee_amount', 18, 2)->default(0)->after('discount_amount');
                }
            });
        }

        if (Schema::connection($this->connection)->hasTable('loans')) {
            Schema::connection($this->connection)->table('loans', function (Blueprint $table) {
                if (! Schema::connection($this->connection)->hasColumn('loans', 'write_off_amount')) {
                    $table->decimal('write_off_amount', 18, 2)->default(0)->after('written_off_at');
                }
                if (! Schema::connection($this->connection)->hasColumn('loans', 'write_off_principal')) {
                    $table->decimal('write_off_principal', 18, 2)->default(0)->after('write_off_amount');
                }
                if (! Schema::connection($this->connection)->hasColumn('loans', 'write_off_interest')) {
                    $table->decimal('write_off_interest', 18, 2)->default(0)->after('write_off_principal');
                }
                if (! Schema::connection($this->connection)->hasColumn('loans', 'write_off_penalty')) {
                    $table->decimal('write_off_penalty', 18, 2)->default(0)->after('write_off_interest');
                }
                if (! Schema::connection($this->connection)->hasColumn('loans', 'write_off_reason')) {
                    $table->text('write_off_reason')->nullable()->after('write_off_penalty');
                }
                if (! Schema::connection($this->connection)->hasColumn('loans', 'written_off_by')) {
                    $table->unsignedBigInteger('written_off_by')->nullable()->after('write_off_reason');
                }
            });
        }

        if (Schema::connection($this->connection)->hasTable('loan_items')) {
            Schema::connection($this->connection)->table('loan_items', function (Blueprint $table) {
                if (! Schema::connection($this->connection)->hasColumn('loan_items', 'cost_price')) {
                    $table->decimal('cost_price', 18, 2)->nullable()->after('unit_price');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::connection($this->connection)->hasTable('loan_payments') && Schema::connection($this->connection)->hasColumn('loan_payments', 'fee_amount')) {
            Schema::connection($this->connection)->table('loan_payments', function (Blueprint $table) {
                $table->dropColumn('fee_amount');
            });
        }

        if (Schema::connection($this->connection)->hasTable('loans')) {
            $dropCols = array_values(array_filter([
                'write_off_amount',
                'write_off_principal',
                'write_off_interest',
                'write_off_penalty',
                'write_off_reason',
                'written_off_by',
            ], fn ($col) => Schema::connection($this->connection)->hasColumn('loans', $col)));

            if (! empty($dropCols)) {
                Schema::connection($this->connection)->table('loans', function (Blueprint $table) use ($dropCols) {
                    $table->dropColumn($dropCols);
                });
            }
        }

        if (Schema::connection($this->connection)->hasTable('loan_items') && Schema::connection($this->connection)->hasColumn('loan_items', 'cost_price')) {
            Schema::connection($this->connection)->table('loan_items', function (Blueprint $table) {
                $table->dropColumn('cost_price');
            });
        }
    }
};
