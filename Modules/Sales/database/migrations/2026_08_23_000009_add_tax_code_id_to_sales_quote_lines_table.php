<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_quote_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_quote_lines', 'tax_code_id')) {
                $table->foreignId('tax_code_id')->nullable()->after('product_variant_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_quote_lines', function (Blueprint $table) {
            if (Schema::hasColumn('sales_quote_lines', 'tax_code_id')) {
                $table->dropColumn('tax_code_id');
            }
        });
    }
};
