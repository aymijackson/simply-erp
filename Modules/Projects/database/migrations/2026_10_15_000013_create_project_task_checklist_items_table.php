<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_task_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_task_checklist_id')->constrained('project_task_checklists')->onDelete('cascade');
            $table->string('label');
            $table->decimal('weight', 8, 2)->default(1);
            $table->decimal('max_score', 8, 2)->nullable()->default(100);
            $table->decimal('achieved_score', 8, 2)->nullable();
            $table->boolean('is_checked')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('checked_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_task_checklist_items');
    }
};
