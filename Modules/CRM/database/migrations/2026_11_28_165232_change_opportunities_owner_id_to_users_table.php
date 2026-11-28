<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Same correction as leads.assigned_to and activities.owner_id (see
 * change_leads_assigned_to_to_users_table / change_activities_owner_id_to_users_table):
 * opportunities.owner_id pointed at employees.id, but Users are this app's
 * real "who can own this" pool. Repoints the FK at users, remapping each
 * opportunity's owner_id to that employee's linked user_id (falling back
 * to the opportunity's own created_by since owner_id is NOT NULL).
 */
return new class extends Migration
{
    private function existingForeignKey(): ?string
    {
        $row = DB::selectOne("
            SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'opportunities'
              AND COLUMN_NAME = 'owner_id' AND REFERENCED_TABLE_NAME IS NOT NULL
        ");

        return $row?->CONSTRAINT_NAME;
    }

    public function up(): void
    {
        // Live "opportunities" table predates this module's own
        // create-table migration (that one no-ops via hasTable()), so
        // owner_id's ->constrained('employees') never actually ran -
        // only drop a FK if one is really there.
        if ($fk = $this->existingForeignKey()) {
            Schema::table('opportunities', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        DB::table('opportunities')->get(['id', 'owner_id', 'created_by'])->each(function ($opportunity) {
            $userId = DB::table('employees')->where('id', $opportunity->owner_id)->value('user_id')
                ?? $opportunity->created_by;

            if ($userId && (int) $userId !== (int) $opportunity->owner_id) {
                DB::table('opportunities')->where('id', $opportunity->id)->update(['owner_id' => $userId]);
            }
        });

        Schema::table('opportunities', function (Blueprint $table) {
            $table->foreign('owner_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        if ($fk = $this->existingForeignKey()) {
            Schema::table('opportunities', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        // Data is not remapped back to employee ids - not reversible
        // (a user may not have a corresponding employee row at all).
    }
};
