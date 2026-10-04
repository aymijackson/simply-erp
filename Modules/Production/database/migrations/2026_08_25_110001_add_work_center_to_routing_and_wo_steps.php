<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Binds a Routing Step to a Work Center with a planned duration - the
 * RoutingStep model has listed 'duration_minutes' in $fillable since it
 * was written, but the column never existed on the live table. Also adds
 * the same work_center_id as a snapshot column on work_order_steps
 * (planned_minutes already exists there, unused until now).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('routing_steps', function (Blueprint $table) {
            if (!Schema::hasColumn('routing_steps', 'work_center_id')) {
                $table->foreignId('work_center_id')->nullable()->after('routing_id')
                    ->constrained('work_centers')->nullOnDelete();
            }
            if (!Schema::hasColumn('routing_steps', 'duration_minutes')) {
                $table->decimal('duration_minutes', 8, 2)->nullable()->after('instructions');
            }
        });

        Schema::table('work_order_steps', function (Blueprint $table) {
            if (!Schema::hasColumn('work_order_steps', 'work_center_id')) {
                $table->foreignId('work_center_id')->nullable()->after('routing_step_id')
                    ->constrained('work_centers')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_order_steps', function (Blueprint $table) {
            if (Schema::hasColumn('work_order_steps', 'work_center_id')) {
                $table->dropConstrainedForeignId('work_center_id');
            }
        });

        Schema::table('routing_steps', function (Blueprint $table) {
            if (Schema::hasColumn('routing_steps', 'duration_minutes')) {
                $table->dropColumn('duration_minutes');
            }
            if (Schema::hasColumn('routing_steps', 'work_center_id')) {
                $table->dropConstrainedForeignId('work_center_id');
            }
        });
    }
};
