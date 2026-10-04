<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_quotes', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_quotes', 'site_location')) {
                $table->string('site_location')->nullable()->after('customer_id');
            }
            if (!Schema::hasColumn('sales_quotes', 'site_state')) {
                $table->string('site_state')->nullable()->after('site_location');
            }
            if (!Schema::hasColumn('sales_quotes', 'vat_rate')) {
                $table->decimal('vat_rate', 5, 2)->nullable()->after('tax_total');
            }
            if (!Schema::hasColumn('sales_quotes', 'delivery_installation_amount')) {
                $table->decimal('delivery_installation_amount', 12, 2)->default(0)->after('vat_rate');
            }
            if (!Schema::hasColumn('sales_quotes', 'upfront_percent')) {
                $table->decimal('upfront_percent', 5, 2)->nullable()->after('delivery_installation_amount');
            }
            if (!Schema::hasColumn('sales_quotes', 'lead_time')) {
                $table->string('lead_time')->nullable()->after('upfront_percent');
            }
            if (!Schema::hasColumn('sales_quotes', 'other_comments')) {
                $table->text('other_comments')->nullable()->after('lead_time');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_quotes', function (Blueprint $table) {
            foreach (['other_comments', 'lead_time', 'upfront_percent', 'delivery_installation_amount', 'vat_rate', 'site_state', 'site_location'] as $col) {
                if (Schema::hasColumn('sales_quotes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
