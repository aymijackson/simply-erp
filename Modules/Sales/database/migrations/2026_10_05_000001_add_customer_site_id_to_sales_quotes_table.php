<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_quotes', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_quotes', 'customer_site_id')) {
                $table->foreignId('customer_site_id')->nullable()->after('site_state')
                    ->constrained('customer_sites')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_quotes', function (Blueprint $table) {
            if (Schema::hasColumn('sales_quotes', 'customer_site_id')) {
                $table->dropConstrainedForeignId('customer_site_id');
            }
        });
    }
};
