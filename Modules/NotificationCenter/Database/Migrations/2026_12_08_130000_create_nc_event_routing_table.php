<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4: per business and per event, who sends — the legacy Groups (default) or the Rules.
 * Switching back to "legacy" is the rollback. Logs get the destination/thread/business so
 * rule sends can be retried and shown.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('nc_event_routing')) {
            Schema::create('nc_event_routing', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id');
                $table->string('event_key', 100);
                $table->string('mode', 20)->default('legacy'); // legacy | rules
                $table->unsignedBigInteger('switched_by')->nullable();
                $table->timestamp('switched_at')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'event_key'], 'nc_event_routing_unique');
                $table->index(['event_key', 'mode'], 'nc_event_routing_mode');
            });
        }

        Schema::table('notification_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('notification_logs', 'business_id')) {
                $table->unsignedBigInteger('business_id')->nullable()->index()->after('id');
            }
            if (! Schema::hasColumn('notification_logs', 'destination_id')) {
                $table->unsignedBigInteger('destination_id')->nullable()->index()->after('group_id');
            }
            if (! Schema::hasColumn('notification_logs', 'message_thread_id')) {
                $table->unsignedBigInteger('message_thread_id')->nullable()->after('destination_id');
            }
        });
    }

    public function down()
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            foreach (['message_thread_id', 'destination_id', 'business_id'] as $col) {
                if (Schema::hasColumn('notification_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
        Schema::dropIfExists('nc_event_routing');
    }
};
