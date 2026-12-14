<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_stock_report_schedules')) {
            return;
        }

        Schema::create('notification_stock_report_schedules', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('business_id')->nullable()->index();
            $table->string('name', 120)->nullable();
            $table->string('period', 16)->default('daily'); // daily | weekly
            $table->string('schedule_time', 5)->default('08:00'); // HH:MM
            $table->unsignedTinyInteger('schedule_weekday')->nullable(); // 1..7 (ISO) for weekly
            $table->unsignedInteger('location_id')->nullable()->index(); // null = all active branches
            $table->string('chat_id', 64);
            $table->string('chat_label', 120)->nullable();
            $table->boolean('send_text')->default(true);
            $table->boolean('send_pdf')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('last_sent_on', 10)->nullable(); // YYYY-MM-DD
            $table->string('schedule_attempts', 20)->nullable(); // YYYY-MM-DD|N
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_stock_report_schedules');
    }
};
