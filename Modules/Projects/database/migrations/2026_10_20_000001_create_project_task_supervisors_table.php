<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * project_tasks.supervisor_id was a single FK - replaced with a pivot so a
 * task can have more than one supervisor. Existing non-null values are
 * copied into the pivot before the column is dropped, so no data is lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_task_supervisors')) {
            Schema::create('project_task_supervisors', function (Blueprint $table) {
                $table->id();
                $table->foreignId('project_task_id')->constrained('project_tasks')->onDelete('cascade');
                $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
                $table->timestamps();

                $table->unique(['project_task_id', 'user_id'], 'uq_pts_task_user');
            });
        }

        if (Schema::hasColumn('project_tasks', 'supervisor_id')) {
            $now = now();
            DB::table('project_tasks')
                ->whereNotNull('supervisor_id')
                ->select('id', 'supervisor_id')
                ->orderBy('id')
                ->chunk(500, function ($rows) use ($now) {
                    $insert = $rows->map(fn ($row) => [
                        'project_task_id' => $row->id,
                        'user_id'         => $row->supervisor_id,
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ])->all();

                    if ($insert) {
                        DB::table('project_task_supervisors')->insertOrIgnore($insert);
                    }
                });

            Schema::table('project_tasks', function (Blueprint $table) {
                $table->dropConstrainedForeignId('supervisor_id');
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('project_tasks', 'supervisor_id')) {
            Schema::table('project_tasks', function (Blueprint $table) {
                $table->foreignId('supervisor_id')->nullable()->after('description')->constrained('users')->nullOnDelete();
            });
        }

        Schema::dropIfExists('project_task_supervisors');
    }
};
