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
        Schema::create('lead_cadences', function (Blueprint $table) {
            $table->id();

            $table->foreignId('lead_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->unsignedSmallInteger('steps_sent')->default(0);
            $table->date('step_anchor_on')->nullable();
            $table->date('next_follow_up_on')->nullable();
            $table->timestamp('first_contact_at')->nullable();
            $table->timestamp('last_contact_at')->nullable();
            $table->timestamp('ended_at')->nullable();

            $table->timestamps();

            $table->index(['status', 'next_follow_up_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_cadences');
    }
};
