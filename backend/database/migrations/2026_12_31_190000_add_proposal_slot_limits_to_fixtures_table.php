<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            if (!Schema::hasColumn('fixtures', 'proposal_slot_limits')) {
                $table->json('proposal_slot_limits')->nullable()->after('proposed_dates');
            }
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            if (Schema::hasColumn('fixtures', 'proposal_slot_limits')) {
                $table->dropColumn('proposal_slot_limits');
            }
        });
    }
};
