<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            $table->dateTime('date')->nullable()->change();

            if (!Schema::hasColumn('fixtures', 'proposed_dates')) {
                $table->json('proposed_dates')->nullable()->after('date');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_token')) {
                $table->string('proposal_token', 64)->nullable()->unique()->after('email_sent_at');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_sent')) {
                $table->boolean('proposal_sent')->default(false)->after('proposal_token');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_sent_at')) {
                $table->dateTime('proposal_sent_at')->nullable()->after('proposal_sent');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_expires_at')) {
                $table->dateTime('proposal_expires_at')->nullable()->after('proposal_sent_at');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_selected_date')) {
                $table->dateTime('proposal_selected_date')->nullable()->after('proposal_expires_at');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_responded_at')) {
                $table->dateTime('proposal_responded_at')->nullable()->after('proposal_selected_date');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_responded_by')) {
                $table->string('proposal_responded_by')->nullable()->after('proposal_responded_at');
            }
            if (!Schema::hasColumn('fixtures', 'proposal_locked')) {
                $table->boolean('proposal_locked')->default(false)->after('proposal_responded_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $table) {
            $columns = [
                'proposed_dates',
                'proposal_token',
                'proposal_sent',
                'proposal_sent_at',
                'proposal_expires_at',
                'proposal_selected_date',
                'proposal_responded_at',
                'proposal_responded_by',
                'proposal_locked',
            ];
            foreach ($columns as $col) {
                if (Schema::hasColumn('fixtures', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
