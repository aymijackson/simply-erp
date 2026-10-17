<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            if (!Schema::hasColumn('work_orders', 'good_qty')) {
                $table->decimal('good_qty', 14, 4)->nullable()->after('quantity_to_produce');
            }
            if (!Schema::hasColumn('work_orders', 'scrap_qty')) {
                $table->decimal('scrap_qty', 14, 4)->nullable()->after('good_qty');
            }
            if (!Schema::hasColumn('work_orders', 'yield_percent')) {
                $table->decimal('yield_percent', 5, 2)->nullable()->after('scrap_qty');
            }
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            foreach (['yield_percent', 'scrap_qty', 'good_qty'] as $col) {
                if (Schema::hasColumn('work_orders', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
