<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hse_inspection_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hse_inspection_id')->constrained('hse_inspections')->onDelete('cascade');
            $table->string('label');
            $table->boolean('is_checked')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['hse_inspection_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hse_inspection_checklist_items');
    }
};
