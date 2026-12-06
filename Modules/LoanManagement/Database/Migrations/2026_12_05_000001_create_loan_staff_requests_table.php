<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_loan';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasTable('loan_staff_requests')) {
            return;
        }

        Schema::connection($this->connection)->create('loan_staff_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_no', 100)->unique();
            $table->date('request_date')->nullable()->index();

            // 01. Employee Information (linked from HR DB + editable snapshot)
            $table->unsignedBigInteger('hr_user_id')->nullable()->index();
            $table->string('staff_name', 191);
            $table->string('staff_code', 100)->nullable()->index();
            $table->string('staff_position', 191)->nullable();
            $table->string('staff_department', 191)->nullable();
            $table->string('staff_branch', 191)->nullable();
            $table->date('joining_date')->nullable();
            $table->decimal('basic_salary', 14, 2)->default(0);
            $table->string('staff_phone', 50)->nullable();

            // Optional link to LoanManagement location
            $table->unsignedBigInteger('business_location_id')->nullable()->index();
            $table->string('location_name_snapshot', 191)->nullable();

            // 02. Product Information
            $table->unsignedBigInteger('loan_product_id')->nullable()->index();
            $table->string('product_name', 255);
            $table->string('product_model_spec', 255)->nullable();
            $table->decimal('quantity', 10, 2)->default(1);
            $table->decimal('total_price', 14, 2)->default(0);

            // 03. Installment Details
            $table->decimal('down_payment', 14, 2)->default(0);
            $table->decimal('balance_amount', 14, 2)->default(0);
            $table->unsignedInteger('term_months')->default(6);
            $table->decimal('monthly_payment', 14, 2)->default(0);
            $table->unsignedTinyInteger('payment_day')->nullable();
            $table->date('first_due_date')->nullable();
            $table->string('payment_method', 50)->default('payroll_deduction'); // cash, payroll_deduction, other
            $table->string('payment_method_other', 191)->nullable();

            // 04. Security Terms (A, B, C - optional, can be checked later)
            $table->string('security_term', 10)->nullable()->default(null);

            // 05. Declaration
            $table->string('applicant_signature_name', 191)->nullable();
            $table->date('declaration_date')->nullable();

            // 06. Review & Approval (4 stages)
            $table->string('dept_manager_status', 30)->default('pending'); // pending, approved, rejected
            $table->string('dept_manager_name', 191)->nullable();
            $table->timestamp('dept_manager_at')->nullable();

            $table->string('hr_status', 30)->default('pending'); // pending, verified, rejected
            $table->string('hr_name', 191)->nullable();
            $table->timestamp('hr_at')->nullable();

            $table->string('accounting_status', 30)->default('pending'); // pending, verified, rejected
            $table->string('accounting_name', 191)->nullable();
            $table->timestamp('accounting_at')->nullable();

            $table->string('gm_status', 30)->default('pending'); // pending, approved, rejected
            $table->string('gm_name', 191)->nullable();
            $table->timestamp('gm_at')->nullable();

            $table->text('remarks')->nullable();

            // Workflow & Loan conversion
            $table->string('status', 40)->default('pending')->index(); // draft, pending, approved, rejected, converted, cancelled
            $table->unsignedBigInteger('converted_loan_id')->nullable()->index();
            $table->timestamp('converted_at')->nullable();

            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('updated_by')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('loan_staff_requests');
    }
};
