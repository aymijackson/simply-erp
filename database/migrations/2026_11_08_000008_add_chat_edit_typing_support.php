<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('body');
        });

        Schema::table('chat_conversation_participants', function (Blueprint $table) {
            // Last time this participant's client pinged "I'm typing" -
            // read back within a short window (a few seconds) to show a
            // live-enough "X is typing..." indicator without a websocket;
            // naturally goes stale on its own once they stop, no explicit
            // "stopped typing" signal needed.
            $table->timestamp('typing_at')->nullable()->after('last_read_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropColumn('edited_at');
        });

        Schema::table('chat_conversation_participants', function (Blueprint $table) {
            $table->dropColumn('typing_at');
        });
    }
};
