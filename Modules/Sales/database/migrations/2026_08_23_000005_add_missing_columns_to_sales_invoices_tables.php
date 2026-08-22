<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_invoices', 'reference')) {
                $table->string('reference')->nullable()->after('currency_code');
            }
            if (!Schema::hasColumn('sales_invoices', 'remarks')) {
                $table->text('remarks')->nullable()->after('reference');
            }
            if (!Schema::hasColumn('sales_invoices', 'posted_by')) {
                $table->foreignId('posted_by')->nullable()->after('posted_at');
            }
            if (!Schema::hasColumn('sales_invoices', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('posted_by');
            }
            if (!Schema::hasColumn('sales_invoices', 'cancelled_by')) {
                $table->foreignId('cancelled_by')->nullable()->after('cancelled_at');
            }
        });

        Schema::table('sales_invoice_lines', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_invoice_lines', 'sales_order_line_id')) {
                $table->foreignId('sales_order_line_id')->nullable()->after('sales_invoice_id');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'line_type')) {
                $table->string('line_type')->default('item')->after('product_variant_id');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'charge_code')) {
                $table->string('charge_code')->nullable()->after('line_type');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'qty_to_invoice')) {
                $table->decimal('qty_to_invoice', 15, 4)->default(0)->after('description');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'line_total')) {
                $table->decimal('line_total', 15, 4)->default(0)->after('unit_price');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'is_taxable')) {
                $table->boolean('is_taxable')->default(false)->after('line_total');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'tax_rate')) {
                $table->decimal('tax_rate', 8, 4)->nullable()->after('is_taxable');
            }
            if (!Schema::hasColumn('sales_invoice_lines', 'tax_amount')) {
                $table->decimal('tax_amount', 15, 4)->default(0)->after('tax_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table) {
            foreach (['sales_order_line_id','line_type','charge_code','qty_to_invoice','line_total','is_taxable','tax_rate','tax_amount'] as $col) {
                if (Schema::hasColumn('sales_invoice_lines', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            foreach (['reference','remarks','posted_by','cancelled_at','cancelled_by'] as $col) {
                if (Schema::hasColumn('sales_invoices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
