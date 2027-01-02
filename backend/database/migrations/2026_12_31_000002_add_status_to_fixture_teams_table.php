<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixture_teams', function (Blueprint $table) {
            if (!Schema::hasColumn('fixture_teams', 'status')) {
                $table->string('status', 20)->default('active')->after('away');
            }
        });
    }

    public function down(): void
    {
        Schema::table('fixture_teams', function (Blueprint $table) {
            if (Schema::hasColumn('fixture_teams', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};
