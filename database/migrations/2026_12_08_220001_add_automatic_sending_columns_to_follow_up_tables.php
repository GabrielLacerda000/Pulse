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
        Schema::table('lead_cadences', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false);
        });

        Schema::table('follow_up_batches', function (Blueprint $table) {
            $table->boolean('is_automatic')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lead_cadences', function (Blueprint $table) {
            $table->dropColumn('is_automatic');
        });

        Schema::table('follow_up_batches', function (Blueprint $table) {
            $table->dropColumn('is_automatic');
        });
    }
};
