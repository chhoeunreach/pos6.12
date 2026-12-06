<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'mysql_loan';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasTable('loan_staff_requests')
            && Schema::connection($this->connection)->hasColumn('loan_staff_requests', 'security_term')) {
            DB::connection($this->connection)->statement('ALTER TABLE `loan_staff_requests` MODIFY `security_term` VARCHAR(10) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::connection($this->connection)->hasTable('loan_staff_requests')
            && Schema::connection($this->connection)->hasColumn('loan_staff_requests', 'security_term')) {
            DB::connection($this->connection)->statement("UPDATE `loan_staff_requests` SET `security_term` = 'A' WHERE `security_term` IS NULL");
            DB::connection($this->connection)->statement("ALTER TABLE `loan_staff_requests` MODIFY `security_term` VARCHAR(10) NOT NULL DEFAULT 'A'");
        }
    }
};
