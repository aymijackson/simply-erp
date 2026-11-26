<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('measurement_schedule_rows', function (Blueprint $table) {
            $table->unsignedBigInteger('converted_boq_line_id')->nullable()->after('values');
            $table->unsignedBigInteger('converted_quote_line_id')->nullable()->after('converted_boq_line_id');
            $table->foreign('converted_boq_line_id')->references('id')->on('boq_lines')->nullOnDelete();
            $table->foreign('converted_quote_line_id')->references('id')->on('sales_quote_lines')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('measurement_schedule_rows', function (Blueprint $table) {
            $table->dropForeign(['converted_boq_line_id']);
            $table->dropForeign(['converted_quote_line_id']);
            $table->dropColumn(['converted_boq_line_id', 'converted_quote_line_id']);
        });
    }
};
