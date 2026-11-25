<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reversing a journal used to set the original's status to "reversed",
 * which dropped it out of every report (they read status = posted) while
 * its reversal stayed in — so reports showed the negative of the original
 * instead of zero. A reversed journal now stays "posted" and is marked by
 * reversed_at; this puts existing ones back.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('finance_journal_entries')
            ->where('status', 'reversed')
            ->update([
                'status' => 'posted',
                'reversed_at' => DB::raw('COALESCE(reversed_at, updated_at)'),
            ]);
    }

    public function down(): void
    {
        DB::table('finance_journal_entries')
            ->where('status', 'posted')
            ->whereNotNull('reversed_at')
            ->update(['status' => 'reversed']);
    }
};
