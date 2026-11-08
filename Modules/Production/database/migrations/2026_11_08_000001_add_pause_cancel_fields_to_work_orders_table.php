<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable()->after('released_at');
            $table->timestamp('cancelled_at')->nullable()->after('paused_at');
            $table->string('cancel_reason', 255)->nullable()->after('cancelled_at');
        });
    }

    public function down(): void
    {
        Schema::table('work_orders', function (Blueprint $table) {
            $table->dropColumn(['paused_at', 'cancelled_at', 'cancel_reason']);
        });
    }
};
