<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grants a user visibility into companies BEYOND their home company
 * (users.company_id, unchanged). A user's full visibility set is
 * {users.company_id} UNION {company_user rows} - assigning here only
 * ever adds access, it never removes the home company.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('company_user')) {
            return;
        }

        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->primary(['company_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user');
    }
};
