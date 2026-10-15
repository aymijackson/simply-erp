<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_task_dependencies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_task_id')->constrained('project_tasks')->onDelete('cascade');
            $table->foreignId('depends_on_task_id')->constrained('project_tasks')->onDelete('cascade');
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['project_task_id', 'depends_on_task_id'], 'uq_ptd_task_dep');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_task_dependencies');
    }
};
