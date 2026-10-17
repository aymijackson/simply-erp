<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hr_contracts', function (Blueprint $table) {
            if (!Schema::hasColumn('hr_contracts', 'hourly_rate')) {
                $table->decimal('hourly_rate', 12, 2)->nullable()->after('basic_salary');
            }
        });
    }

    public function down(): void
    {
        Schema::table('hr_contracts', function (Blueprint $table) {
            if (Schema::hasColumn('hr_contracts', 'hourly_rate')) {
                $table->dropColumn('hourly_rate');
            }
        });
    }
};
