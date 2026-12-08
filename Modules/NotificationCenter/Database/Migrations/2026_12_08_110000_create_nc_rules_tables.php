<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 of the Notification Center redesign: rules.
 * A rule = event + conditions + format → many destinations.
 * Sending still uses the legacy notification_groups until phase 3–4 (shadow, then switch).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('nc_rules')) {
            Schema::create('nc_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id')->index();
                $table->string('name');
                $table->string('event_key', 100)->index();
                // Typed conditions validated against the event definition, e.g.
                // {"from_location_ids":[1,4]} / {"location_ids":[8]} / {"min_amount":500}
                $table->json('conditions')->nullable();
                $table->boolean('send_text')->default(true);
                $table->boolean('send_pdf')->default(true);
                $table->unsignedBigInteger('template_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('note')->nullable();
                // Traceability for rules created from a legacy notification_groups row (phase 3 compares them).
                $table->unsignedBigInteger('legacy_group_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'legacy_group_id'], 'nc_rules_legacy_unique');
                $table->index(['business_id', 'event_key', 'is_active'], 'nc_rules_lookup');
            });
        }

        if (! Schema::hasTable('nc_rule_destinations')) {
            Schema::create('nc_rule_destinations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('rule_id');
                $table->unsignedBigInteger('destination_id')->index();
                $table->timestamps();

                $table->unique(['rule_id', 'destination_id'], 'nc_rule_destinations_unique');
                $table->foreign('rule_id')->references('id')->on('nc_rules')->cascadeOnDelete();
                $table->foreign('destination_id')->references('id')->on('nc_destinations')->cascadeOnDelete();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('nc_rule_destinations');
        Schema::dropIfExists('nc_rules');
    }
};
