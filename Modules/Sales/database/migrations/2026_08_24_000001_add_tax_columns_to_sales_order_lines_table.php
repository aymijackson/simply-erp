<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_order_lines', 'tax_code_id')) {
                $table->foreignId('tax_code_id')->nullable()->after('unit_price');
            }
            if (!Schema::hasColumn('sales_order_lines', 'tax_rate')) {
                $table->decimal('tax_rate', 8, 4)->nullable()->after('tax_code_id');
            }
            if (!Schema::hasColumn('sales_order_lines', 'tax_amount')) {
                $table->decimal('tax_amount', 18, 4)->nullable()->after('tax_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $table) {
            foreach (['tax_code_id', 'tax_rate', 'tax_amount'] as $col) {
                if (Schema::hasColumn('sales_order_lines', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
