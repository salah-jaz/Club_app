<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixture_teams', function (Blueprint $table) {
            $table->text('away')->change();
        });
    }

    public function down(): void
    {
        Schema::table('fixture_teams', function (Blueprint $table) {
            $table->string('away', 255)->change();
        });
    }
};
