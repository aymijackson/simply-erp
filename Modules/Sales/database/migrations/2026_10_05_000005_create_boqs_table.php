<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A Bill of Quantities - a distinct document type from Sales Quotes, used
 * for more elaborate projects (tendering/costing, not a client-facing
 * payment quote). customer_id/customer_site_id are nullable because a BoQ
 * is often prepared before a client/contract is finalized.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('boqs')) {
            return;
        }

        Schema::create('boqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('customer_site_id')->nullable()->constrained('customer_sites')->nullOnDelete();
            $table->string('boq_no');
            $table->string('project_name');
            $table->date('boq_date');
            $table->string('status')->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('boqs');
    }
};
