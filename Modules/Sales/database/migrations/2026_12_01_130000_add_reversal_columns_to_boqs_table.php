<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets an issued BoQ be reversed (unlocked back to draft for correction)
 * instead of staying permanently frozen once issued - the gap the user
 * hit asking "how do i reverse an issued boq". No downstream
 * ProjectCost/GL writes happen on issue, so reversal is a simple status
 * flip with an audit trail, not a linked-reversal-record pattern like
 * GL journal entries need.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boqs', function (Blueprint $table) {
            $table->timestamp('reversed_at')->nullable()->after('status');
            $table->foreignId('reversed_by')->nullable()->after('reversed_at')->constrained('users')->nullOnDelete();
            $table->text('reversal_reason')->nullable()->after('reversed_by');
        });
    }

    public function down(): void
    {
        Schema::table('boqs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reversed_by');
            $table->dropColumn(['reversed_at', 'reversal_reason']);
        });
    }
};
