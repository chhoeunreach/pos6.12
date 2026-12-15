<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait CreatesActivityLog
{
    protected function createActivityLog(): void
    {
        Schema::create('activity_log', function (Blueprint $t) {
            $t->increments('id'); $t->string('log_name')->nullable(); $t->string('description'); $t->string('subject_type')->nullable(); $t->integer('subject_id')->nullable();
            $t->string('causer_type')->nullable(); $t->integer('causer_id')->nullable(); $t->integer('business_id')->nullable(); $t->text('properties')->nullable(); $t->timestamps();
        });
        if (!Schema::hasTable('variations')) {
            Schema::create('variations', function (Blueprint $t) { $t->integer('id'); $t->string('sub_sku')->nullable(); });
        }
    }

    protected function lastActivity(): object
    {
        $activity = DB::table('activity_log')->orderByDesc('id')->first();
        $activity->properties = json_decode($activity->properties, true);

        return $activity;
    }
}
