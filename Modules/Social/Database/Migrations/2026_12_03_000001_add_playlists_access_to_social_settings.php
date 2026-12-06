<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::connection('mysql_feed')->hasTable('social_settings')) {
            return;
        }

        if (!Schema::connection('mysql_feed')->hasColumn('social_settings', 'public_playlists_enabled')) {
            Schema::connection('mysql_feed')->table('social_settings', function (Blueprint $table) {
                $table->boolean('public_playlists_enabled')
                    ->default(true)
                    ->after('public_feed_enabled');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::connection('mysql_feed')->hasTable('social_settings')) {
            return;
        }

        if (Schema::connection('mysql_feed')->hasColumn('social_settings', 'public_playlists_enabled')) {
            Schema::connection('mysql_feed')->table('social_settings', function (Blueprint $table) {
                $table->dropColumn('public_playlists_enabled');
            });
        }
    }
};
