<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql_feed')->create('social_customer_auto_approvals', function (Blueprint $table) {
            $table->unsignedBigInteger('customer_id')->primary();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql_feed')->dropIfExists('social_customer_auto_approvals');
    }
};
