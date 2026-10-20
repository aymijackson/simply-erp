<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App\Models\SystemNotification (table `notifications`) and
 * App\Http\Controllers\NotificationController (full read/mark-read/
 * delete/unreadCount/latestDropdown implementation - the bell-icon UI)
 * both already existed, fully wired into the layout, but this table was
 * never actually created - every query against it has always thrown
 * "Base table or view not found". App\Services\NotificationService::send()
 * (also pre-existing, zero call sites until this change) would have hit
 * the same error the moment anything called it. Found while verifying
 * the new task-assignment notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notifications')) {
            return;
        }

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title');
            $table->text('message')->nullable();
            $table->string('type')->default('info');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'is_read']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
