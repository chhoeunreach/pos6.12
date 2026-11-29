<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_feed')->table('social_settings', function (Blueprint $table) {
            $table->boolean('customer_installment_posting_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_feed')->table('social_settings', function (Blueprint $table) {
            $table->dropColumn('customer_installment_posting_enabled');
        });
    }
};
