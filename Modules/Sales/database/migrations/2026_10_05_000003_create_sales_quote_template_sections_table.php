<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_quote_template_sections')) {
            return;
        }

        Schema::create('sales_quote_template_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('sales_quote_templates')->cascadeOnDelete();
            $table->string('code', 40)->nullable();
            $table->string('title');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quote_template_sections');
    }
};
