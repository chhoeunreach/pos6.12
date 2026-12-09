<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Automatic loan reports to Telegram groups: the groups (chat, branches, which reports),
 * the schedule of each report type, and a log of every send.
 */
return new class extends Migration
{
    protected $connection = 'mysql_loan';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        if (! $schema->hasTable('loan_report_telegram_groups')) {
            $schema->create('loan_report_telegram_groups', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('chat_id', 64);
                $table->text('branch_ids')->nullable();      // JSON array; null = every branch
                $table->text('report_types')->nullable();    // JSON array of report types this group receives
                $table->boolean('send_pdf')->default(true);
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_sent_at')->nullable();
                $table->string('last_status', 20)->nullable();
                $table->text('last_error')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (! $schema->hasTable('loan_report_telegram_schedules')) {
            $schema->create('loan_report_telegram_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('report_type', 30)->unique();
                $table->boolean('is_enabled')->default(false);
                $table->string('send_time', 5)->default('08:00');      // HH:MM, app timezone
                $table->unsignedTinyInteger('weekday')->nullable();     // weekly: 1 = Monday … 7 = Sunday
                $table->unsignedTinyInteger('day_of_month')->nullable(); // monthly: 1–28
                $table->string('covers', 20)->nullable();              // daily: today | yesterday
                $table->string('last_period_key', 40)->nullable();     // the period already sent
                $table->timestamp('last_run_at')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });

            $now = now();
            $defaults = [
                ['report_type' => 'daily', 'is_enabled' => true, 'send_time' => '18:00', 'covers' => 'today'],
                ['report_type' => 'weekly', 'is_enabled' => false, 'send_time' => '08:00', 'weekday' => 1],
                ['report_type' => 'monthly', 'is_enabled' => true, 'send_time' => '08:00', 'day_of_month' => 1],
                ['report_type' => 'yearly', 'is_enabled' => true, 'send_time' => '08:00'],
                ['report_type' => 'closed_yearly', 'is_enabled' => true, 'send_time' => '08:30'],
            ];
            foreach ($defaults as $row) {
                DB::connection($this->connection)->table('loan_report_telegram_schedules')->insert(array_merge(
                    ['weekday' => null, 'day_of_month' => null, 'covers' => null, 'created_at' => $now, 'updated_at' => $now],
                    $row
                ));
            }
        }

        if (! $schema->hasTable('loan_report_telegram_logs')) {
            $schema->create('loan_report_telegram_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('group_id')->nullable()->index();
                $table->string('group_name', 150)->nullable();
                $table->string('report_type', 30);
                $table->string('period_key', 40)->nullable();   // scheduled sends: one delivery per group and period
                $table->text('branch_ids')->nullable();         // JSON: the branches this report covered (who may read the log)
                $table->date('period_from')->nullable();
                $table->date('period_to')->nullable();
                $table->string('trigger', 20)->default('schedule'); // schedule | manual | test
                $table->string('status', 20);                        // sent | partial (text sent, PDF failed) | failed
                $table->text('message')->nullable();
                $table->text('error')->nullable();
                $table->boolean('with_pdf')->default(false);
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable()->index();
                $table->index(['report_type', 'period_key', 'group_id'], 'lrtl_type_period_group');
            });
        }
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->dropIfExists('loan_report_telegram_logs');
        $schema->dropIfExists('loan_report_telegram_schedules');
        $schema->dropIfExists('loan_report_telegram_groups');
    }
};
