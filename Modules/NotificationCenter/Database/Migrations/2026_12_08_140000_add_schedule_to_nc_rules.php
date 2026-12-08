<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5a: a stock-report rule can have its own send time (and weekday for weekly reports).
 * Empty = the time in Settings. Only used when the business sends the report with Rules.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('nc_rules', function (Blueprint $table) {
            if (! Schema::hasColumn('nc_rules', 'schedule_time')) {
                $table->string('schedule_time', 5)->nullable()->after('send_pdf');        // "HH:MM"
                $table->unsignedTinyInteger('schedule_weekday')->nullable()->after('schedule_time'); // ISO 1..7, weekly only
                $table->date('last_sent_on')->nullable()->after('schedule_weekday');      // claimed before sending
                $table->string('schedule_attempts', 20)->nullable()->after('last_sent_on'); // "Y-m-d|n"
            }
        });
    }

    public function down()
    {
        Schema::table('nc_rules', function (Blueprint $table) {
            foreach (['schedule_attempts', 'last_sent_on', 'schedule_weekday', 'schedule_time'] as $col) {
                if (Schema::hasColumn('nc_rules', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
