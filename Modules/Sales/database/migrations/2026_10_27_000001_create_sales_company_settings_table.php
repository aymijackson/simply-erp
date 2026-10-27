<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-company Sales settings, same shape as Finance's
 * finance_company_settings - one row per company, read directly (no
 * generic settings-table indirection) by whatever controller needs the
 * value at request time.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_company_settings')) {
            return;
        }

        Schema::create('sales_company_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->boolean('require_unique_quote_catalog_code')->default(false);
            $table->timestamps();

            $table->unique('company_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_company_settings');
    }
};
