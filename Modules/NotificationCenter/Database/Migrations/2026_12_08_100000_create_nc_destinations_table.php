<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 of the Notification Center redesign: Telegram destinations
 * (group / supergroup / channel / topic), entered once and reused by rules.
 * The legacy notification_groups table is untouched and still drives sending.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('nc_destinations')) {
            return;
        }

        Schema::create('nc_destinations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('business_id')->nullable()->index();
            $table->string('name');
            $table->string('chat_id', 100);
            // Forum topic inside a supergroup; 0 = whole chat (kept non-null so the unique key works).
            $table->unsignedBigInteger('message_thread_id')->default(0);
            $table->string('type', 20)->nullable()->comment('group|supergroup|channel|private');
            $table->unsignedBigInteger('location_id')->nullable()->index()->comment('Optional branch this chat belongs to');
            $table->text('note')->nullable();
            $table->boolean('is_active')->default(true);
            // Filled by "Verify" (Telegram getChat)
            $table->string('telegram_title')->nullable();
            $table->string('telegram_username')->nullable();
            $table->boolean('is_forum')->default(false);
            $table->timestamp('verified_at')->nullable();
            $table->text('last_error')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'chat_id', 'message_thread_id'], 'nc_destinations_unique_chat');
        });
    }

    public function down()
    {
        Schema::dropIfExists('nc_destinations');
    }
};
