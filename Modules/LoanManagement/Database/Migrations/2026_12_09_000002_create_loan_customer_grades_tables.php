<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer grade (A good, B medium, C risk, D bad, N new) worked out each night from the payment history,
 * and a history row each time a customer's grade changes.
 */
return new class extends Migration
{
    protected $connection = 'mysql_loan';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        if (! $schema->hasTable('loan_customer_grades')) {
            $schema->create('loan_customer_grades', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->unique();
                $table->unsignedBigInteger('branch_id')->nullable()->index(); // branch of the latest loan
                $table->string('branch_list', 255)->nullable();               // ",1,4," every branch with a loan of this customer
                $table->char('grade', 1)->index();                           // A B C D N
                $table->char('previous_grade', 1)->nullable();
                $table->decimal('on_time_rate', 5, 1)->nullable();            // % of installments paid on time (12 months)
                $table->unsignedInteger('installments')->default(0);           // installments judged
                $table->unsignedInteger('late_installments')->default(0);
                $table->unsignedInteger('max_late_days')->default(0);          // worst lateness in 12 months
                $table->unsignedInteger('current_dpd')->default(0);            // days past due today
                $table->unsignedInteger('open_loans')->default(0);
                $table->unsignedInteger('closed_loans')->default(0);
                $table->unsignedInteger('broken_promises')->default(0);
                $table->decimal('outstanding', 14, 2)->default(0);
                $table->string('reason', 255)->nullable();
                $table->timestamp('grade_changed_at')->nullable();
                $table->timestamp('computed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('loan_customer_grade_history')) {
            $schema->create('loan_customer_grade_history', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->index();
                $table->char('grade', 1);
                $table->char('previous_grade', 1)->nullable();
                $table->string('reason', 255)->nullable();
                $table->date('graded_on')->index();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->dropIfExists('loan_customer_grade_history');
        $schema->dropIfExists('loan_customer_grades');
    }
};
