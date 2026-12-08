<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 of the Notification Center redesign: shadow compare.
 * Every real send through the legacy Groups also records where the rules WOULD send,
 * without sending anything. A mismatch shows what must be fixed before switching (phase 4).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('nc_shadow_logs')) {
            return;
        }

        Schema::create('nc_shadow_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->index();
            $table->string('event_key', 100);
            $table->string('reference_no')->nullable();
            // Normalized values the rules were matched against (branch ids, amount).
            $table->json('payload')->nullable();
            // [{key, chat_id, thread, send_text, send_pdf, group_ids|rule_ids, location}]
            $table->json('legacy_targets')->nullable();
            $table->json('rule_targets')->nullable();
            // {only_legacy:[key], only_rules:[key], format:[key]}
            $table->json('diff')->nullable();
            $table->boolean('is_match')->default(true);
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'created_at'], 'nc_shadow_logs_recent');
            $table->index(['business_id', 'is_match', 'event_key'], 'nc_shadow_logs_filter');
            $table->index('created_at', 'nc_shadow_logs_prune');
        });
    }

    public function down()
    {
        Schema::dropIfExists('nc_shadow_logs');
    }
};
