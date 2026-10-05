<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A "site" is a project/job location for a customer (e.g. where work is
 * being quoted/executed) - deliberately simpler than customer_addresses
 * (a formal postal address with country/state/city FKs): just a label and
 * free-text location/state, matching exactly what Sales Quotes already
 * stores as site_location/site_state.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_sites')) {
            return;
        }

        Schema::create('customer_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->onDelete('cascade');
            $table->string('name')->nullable();
            $table->string('location');
            $table->string('state')->nullable();
            $table->boolean('is_default')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_sites');
    }
};
