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
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('response_mode')->nullable();
            // Messages up to these ids no longer count: the User's replies once
            // handed back, and the Lead's messages once the Agent dealt with them.
            $table->unsignedBigInteger('handed_back_message_id')->nullable();
            $table->unsignedBigInteger('agent_handled_message_id')->nullable();
        });

        Schema::table('agent_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('reply_delay_seconds')->default(15);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['response_mode', 'handed_back_message_id', 'agent_handled_message_id']);
        });

        Schema::table('agent_settings', function (Blueprint $table) {
            $table->dropColumn('reply_delay_seconds');
        });
    }
};
