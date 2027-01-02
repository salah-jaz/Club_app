<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_away_teams', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120)->unique();
            $table->timestamps();
        });

        Schema::create('fixture_teams', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('year', 20);
            $table->string('grade');
            $table->string('section');
            $table->string('league_group_id');
            $table->foreign('league_group_id')->references('id')->on('league_groups')->onDelete('cascade');
            $table->string('home');
            $table->string('away');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_teams');
        Schema::dropIfExists('fixture_away_teams');
    }
};
