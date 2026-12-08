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
        Schema::create('opt_outs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Digits only, with country code. By number, so it outlives the Lead.
            $table->string('phone');
            // What undoing puts back: Lead id => status before the Opt-out.
            $table->json('previous_lead_statuses')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'phone']);
        });

        Schema::table('suggestions', function (Blueprint $table) {
            $table->boolean('is_opt_out_confirmation')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('suggestions', function (Blueprint $table) {
            $table->dropColumn('is_opt_out_confirmation');
        });

        Schema::dropIfExists('opt_outs');
    }
};
