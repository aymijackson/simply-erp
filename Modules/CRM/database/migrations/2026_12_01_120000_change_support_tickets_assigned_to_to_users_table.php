<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * Same correction as leads.assigned_to / activities.owner_id /
 * opportunities.owner_id: support_tickets.assigned_to pointed at
 * employees.id, but Users are this app's real "who can this be assigned
 * to" pool (employees has 1 row vs 6 users). Repoints the FK at users,
 * remapping each ticket's assigned_to to that employee's linked user_id
 * (assigned_to is nullable, so an unmapped row is just cleared rather than
 * forced to a fallback).
 */
return new class extends Migration
{
    private function existingForeignKey(): ?string
    {
        $row = DB::selectOne("
            SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'support_tickets'
              AND COLUMN_NAME = 'assigned_to' AND REFERENCED_TABLE_NAME IS NOT NULL
        ");

        return $row?->CONSTRAINT_NAME;
    }

    public function up(): void
    {
        if ($fk = $this->existingForeignKey()) {
            Schema::table('support_tickets', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        DB::table('support_tickets')->whereNotNull('assigned_to')->get(['id', 'assigned_to'])->each(function ($ticket) {
            $userId = DB::table('employees')->where('id', $ticket->assigned_to)->value('user_id');

            DB::table('support_tickets')->where('id', $ticket->id)->update(['assigned_to' => $userId]);
        });

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->foreign('assigned_to')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if ($fk = $this->existingForeignKey()) {
            Schema::table('support_tickets', function (Blueprint $table) use ($fk) {
                $table->dropForeign($fk);
            });
        }

        // Data is not remapped back to employee ids - not reversible
        // (a user may not have a corresponding employee row at all).
    }
};
