<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * No supervisor concept existed on WorkOrderTask at all before this -
 * unlike assignees (Employees, work_order_task_assignments), supervisors
 * are system Users: they need a login to act on/be notified about a task
 * in an oversight capacity, same design as Modules\Projects\ProjectTask's
 * supervisors (see project_task_supervisors).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('work_order_task_supervisors')) {
            return;
        }

        Schema::create('work_order_task_supervisors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_task_id', 'fk_wots_wot')->constrained('work_order_tasks')->cascadeOnDelete();
            $table->foreignId('user_id', 'fk_wots_user')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['work_order_task_id', 'user_id'], 'uq_wots_task_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_task_supervisors');
    }
};
