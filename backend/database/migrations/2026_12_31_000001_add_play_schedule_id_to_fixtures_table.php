<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            if (!Schema::hasColumn('fixtures', 'play_schedule_id')) {
                $table->string('play_schedule_id')->nullable()->after('email_sent_at');
                $table->foreign('play_schedule_id')->references('id')->on('play_schedules')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            if (Schema::hasColumn('fixtures', 'play_schedule_id')) {
                $table->dropForeign(['play_schedule_id']);
                $table->dropColumn('play_schedule_id');
            }
        });
    }
};
