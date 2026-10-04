<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fields the quotation letterhead/footer needs that nothing in the app
 * tracks today - set once in Company settings, reused by every quote PDF
 * and Excel export (and available for Invoices later).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            if (!Schema::hasColumn('companies', 'rc_number')) {
                $table->string('rc_number')->nullable()->after('website');
            }
            if (!Schema::hasColumn('companies', 'tagline')) {
                $table->string('tagline')->nullable()->after('rc_number');
            }
            if (!Schema::hasColumn('companies', 'bank_name')) {
                $table->string('bank_name')->nullable()->after('tagline');
            }
            if (!Schema::hasColumn('companies', 'bank_account_name')) {
                $table->string('bank_account_name')->nullable()->after('bank_name');
            }
            if (!Schema::hasColumn('companies', 'bank_account_number')) {
                $table->string('bank_account_number')->nullable()->after('bank_account_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            foreach (['bank_account_number', 'bank_account_name', 'bank_name', 'tagline', 'rc_number'] as $col) {
                if (Schema::hasColumn('companies', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
