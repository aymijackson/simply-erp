<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets the person physically receiving a stock issue acknowledge it
 * themselves (signature or their own password) or have the storekeeper
 * record receipt on their behalf when they're not immediately available -
 * eliminating the need for the recipient to separately log into the ERP
 * just to confirm receipt. The recipient is modelled as an `employees`
 * row (not `users`, unlike requested_by/approved_by/posted_by on this
 * same table) because store/warehouse staff frequently have no ERP login
 * at all - employees.user_id is nullable precisely because of this.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_issues', 'recipient_employee_id')) {
                $table->foreignId('recipient_employee_id')->nullable()->after('posted_at')->constrained('employees')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_issues', 'ack_method')) {
                $table->enum('ack_method', ['signature', 'password', 'proxy'])->nullable()->after('recipient_employee_id');
            }
            if (!Schema::hasColumn('stock_issues', 'ack_signature_path')) {
                $table->string('ack_signature_path')->nullable()->after('ack_method');
            }
            if (!Schema::hasColumn('stock_issues', 'acknowledged_by_user_id')) {
                $table->foreignId('acknowledged_by_user_id')->nullable()->after('ack_signature_path')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_issues', 'acknowledged_at')) {
                $table->timestamp('acknowledged_at')->nullable()->after('acknowledged_by_user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_issues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('acknowledged_by_user_id');
            $table->dropColumn('acknowledged_at');
            $table->dropColumn('ack_signature_path');
            $table->dropColumn('ack_method');
            $table->dropConstrainedForeignId('recipient_employee_id');
        });
    }
};
