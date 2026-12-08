<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5c: a business can add its own Telegram bots; a destination can choose which bot
 * sends to it (empty = the main bot from Settings). Tokens are stored encrypted.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('nc_bots')) {
            Schema::create('nc_bots', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('business_id')->index();
                $table->string('name');
                $table->text('token');                       // encrypted (Laravel Crypt)
                $table->string('token_hash', 64);            // sha256, to refuse adding the same bot twice
                $table->unsignedBigInteger('telegram_bot_id')->nullable();
                $table->string('username')->nullable();
                $table->boolean('is_active')->default(true);
                $table->text('last_error')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['business_id', 'token_hash'], 'nc_bots_unique_token');
            });
        }

        Schema::table('nc_destinations', function (Blueprint $table) {
            if (! Schema::hasColumn('nc_destinations', 'bot_id')) {
                $table->unsignedBigInteger('bot_id')->nullable()->index()->after('message_thread_id');
            }
        });

        // The bot each message was sent with (null = main bot), so Retry uses the same one.
        Schema::table('notification_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('notification_logs', 'bot_id')) {
                $table->unsignedBigInteger('bot_id')->nullable()->after('destination_id');
            }
        });
    }

    public function down()
    {
        Schema::table('notification_logs', function (Blueprint $table) {
            if (Schema::hasColumn('notification_logs', 'bot_id')) {
                $table->dropColumn('bot_id');
            }
        });
        Schema::table('nc_destinations', function (Blueprint $table) {
            if (Schema::hasColumn('nc_destinations', 'bot_id')) {
                $table->dropColumn('bot_id');
            }
        });
        Schema::dropIfExists('nc_bots');
    }
};
