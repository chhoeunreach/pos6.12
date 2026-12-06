<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $schema = Schema::connection('mysql_feed');
        if (!$schema->hasTable('social_posts')) {
            return;
        }

        $schema->table('social_posts', function (Blueprint $table) use ($schema) {
            if (!$schema->hasColumn('social_posts', 'down_payment')) {
                $table->decimal('down_payment', 16, 2)->nullable()->after('price');
            }
            if (!$schema->hasColumn('social_posts', 'installment_plans')) {
                $table->json('installment_plans')->nullable()->after('estimated_monthly_payment');
            }
        });
    }

    public function down(): void
    {
        // Non-destructive down for installed social database.
    }
};
