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
        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('is_automated_greeting')->default(false);
        });

        Schema::table('conversations', function (Blueprint $table) {
            // What the Lead goes back to if its "reply" was only a greeting.
            $table->string('lead_status_before_reply')->nullable();
        });

        Schema::table('lead_cadences', function (Blueprint $table) {
            // Messages up to this id no longer count as replies, once the User
            // put the Lead back.
            $table->unsignedBigInteger('resumed_after_message_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('is_automated_greeting');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('lead_status_before_reply');
        });

        Schema::table('lead_cadences', function (Blueprint $table) {
            $table->dropColumn('resumed_after_message_id');
        });
    }
};
