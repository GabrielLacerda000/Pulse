<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            // How far the User has read: later inbound messages are unread.
            $table->unsignedBigInteger('read_message_id')->nullable();
        });

        // What was here before starts as read.
        DB::table('conversations')->update([
            'read_message_id' => DB::raw('(select max(messages.id) from messages where messages.conversation_id = conversations.id)'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('read_message_id');
        });
    }
};
