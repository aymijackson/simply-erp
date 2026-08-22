<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('sales_payments', 'bank_account_id')) {
                $table->foreignId('bank_account_id')->nullable()->after('customer_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_payments', function (Blueprint $table) {
            if (Schema::hasColumn('sales_payments', 'bank_account_id')) {
                $table->dropColumn('bank_account_id');
            }
        });
    }
};
