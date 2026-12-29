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
        Schema::create('lead_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->timestamp('changed_at');

            $table->index(['lead_id', 'changed_at']);
        });

        // Where each Lead stands as the history starts. Earlier moves are unknown.
        DB::table('lead_status_changes')->insertUsing(
            ['lead_id', 'to_status', 'changed_at'],
            DB::table('leads')->select('id', 'status')->selectRaw('?', [now()->toDateTimeString()]),
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('lead_status_changes');
    }
};
