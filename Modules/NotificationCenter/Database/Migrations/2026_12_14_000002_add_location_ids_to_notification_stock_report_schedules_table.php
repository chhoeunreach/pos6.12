<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_stock_report_schedules') || Schema::hasColumn('notification_stock_report_schedules', 'location_ids')) {
            return;
        }

        Schema::table('notification_stock_report_schedules', function (Blueprint $table) {
            $table->string('location_ids', 255)->nullable()->after('location_id');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_stock_report_schedules') && Schema::hasColumn('notification_stock_report_schedules', 'location_ids')) {
            Schema::table('notification_stock_report_schedules', function (Blueprint $table) {
                $table->dropColumn('location_ids');
            });
        }
    }
};
