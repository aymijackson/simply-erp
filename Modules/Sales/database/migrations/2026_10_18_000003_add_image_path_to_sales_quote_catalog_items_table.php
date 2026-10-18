<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('sales_quote_catalog_items', 'image_path')) {
            return;
        }

        Schema::table('sales_quote_catalog_items', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('default_unit_price');
        });
    }

    public function down(): void
    {
        Schema::table('sales_quote_catalog_items', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }
};
