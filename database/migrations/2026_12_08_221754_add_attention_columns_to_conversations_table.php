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
            $table->timestamp('attention_requested_at')->nullable();
            $table->text('attention_reason')->nullable();
            // A reply by the User after this message answers the request.
            $table->unsignedBigInteger('attention_message_id')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['attention_requested_at', 'attention_reason', 'attention_message_id']);
        });
    }
};
