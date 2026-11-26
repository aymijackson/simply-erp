<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A computation worksheet header. source_type/source_id are a loose
 * (unconstrained) pointer to either a Boq or a SalesQuote - no single FK
 * can target two different tables, same reasoning used for
 * computation_lines.source_line_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('computations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained('projects')->nullOnDelete();
            $table->foreignId('computation_template_id')->constrained('computation_templates')->cascadeOnDelete();
            $table->string('title');
            $table->string('source_type', 20)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('markup_type', 10)->default('percent');
            $table->decimal('markup_value', 15, 2)->default(0);
            $table->string('markup_label')->default('Markup');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('project_id');
            $table->index(['source_type', 'source_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('computations');
    }
};
