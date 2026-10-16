<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    /**
     * Some environments have `project_tasks.status` as a real MySQL ENUM
     * (restricted to the original pending|in_progress|blocked|completed|
     * cancelled set, predating the task-tracking feature's new
     * `submitted_for_review` value) rather than the plain VARCHAR the
     * migration source defines - inserting any value outside that old
     * ENUM's list throws "SQLSTATE[01000]: Warning: 1265 Data truncated
     * for column 'status'" under strict mode. This forces the column to a
     * plain VARCHAR(50) regardless of its current type, which is a no-op
     * on environments where it's already VARCHAR.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE `project_tasks` MODIFY COLUMN `status` VARCHAR(50) NOT NULL DEFAULT 'pending'");
    }

    public function down(): void
    {
        // Intentionally not reversible to the old ENUM - widening a column
        // is always safe to leave in place, and reinstating a narrower
        // ENUM here would risk reintroducing this exact bug.
    }
};
