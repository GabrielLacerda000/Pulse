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
        Schema::table('leads', function (Blueprint $table) {
            // Matching an inbound message to a Lead narrows to the User's Leads
            // with the number, instead of normalizing every Lead's phone.
            $table->string('normalized_phone')->nullable();
            $table->index(['user_id', 'normalized_phone']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'normalized_phone']);
            $table->dropColumn('normalized_phone');
        });
    }
};
