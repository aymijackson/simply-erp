<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Same correction as leads.assigned_to (see
 * change_leads_assigned_to_to_users_table): activities.owner_id pointed at
 * employees.id, but Users are this app's real "who can own this" pool
 * (production has 6 Users vs 1 Employee row). Repoints the FK at users and
 * remaps each activity's owner_id to that employee's linked user_id.
 * owner_id is NOT NULL (unlike leads.assigned_to), so a row whose employee
 * has no linked login falls back to the activity's own created_by instead
 * of being left unmapped.
 */
return new class extends Migration
{
    private function existingForeignKey(): ?string
    {
        $row = DB::selectOne("
            SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'activities'
              AND COLUMN_NAME = 'owner_id' AND REFERENCED_TABLE_NAME IS NOT NULL
        ");

        return $row?->CONSTRAINT_NAME;
    }

    public function up(): void
    {
        // Live "activities" table predates this module's own create-table
        // migration (that one no-ops via hasTable()), so owner_id's
        // ->constrained('employees') never actually ran - only drop a FK
        // if one is really there.
        if ($fk = $this->existingForeignKey()) {
            Schema::table('activities', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        DB::table('activities')->get(['id', 'owner_id', 'created_by'])->each(function ($activity) {
            $userId = DB::table('employees')->where('id', $activity->owner_id)->value('user_id')
                ?? $activity->created_by;

            if ($userId && (int) $userId !== (int) $activity->owner_id) {
                DB::table('activities')->where('id', $activity->id)->update(['owner_id' => $userId]);
            }
        });

        Schema::table('activities', function (Blueprint $table) {
            $table->foreign('owner_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        if ($fk = $this->existingForeignKey()) {
            Schema::table('activities', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        // Data is not remapped back to employee ids - not reversible
        // (a user may not have a corresponding employee row at all).
    }
};
