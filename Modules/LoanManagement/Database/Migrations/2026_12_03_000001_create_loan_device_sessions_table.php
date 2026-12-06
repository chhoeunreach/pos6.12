<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql_loan');
        if ($schema->hasTable('loan_device_sessions')) {
            return;
        }

        $schema->create('loan_device_sessions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('business_id')->nullable()->index();
            $table->string('user_type', 24)->index(); // customer | staff
            $table->unsignedBigInteger('user_id')->index();
            $table->string('user_name', 191)->nullable();
            $table->string('user_phone', 64)->nullable();
            $table->string('device_id', 128)->index();
            $table->string('device_name', 191)->nullable();
            $table->string('platform', 32)->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('token_id', 128)->nullable()->index();
            $table->string('approval_code', 80)->nullable();
            $table->string('approval_status', 24)->default('approved')->index(); // pending | approved | rejected | terminated
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('terminated_by')->nullable();
            $table->timestamp('terminated_at')->nullable();
            $table->string('termination_reason', 255)->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->timestamps();

            $table->index(['user_type', 'user_id', 'device_id'], 'lds_user_device_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_loan')->dropIfExists('loan_device_sessions');
    }
};
