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
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('status_changed_at')->nullable();

            $table->index(['user_id', 'status', 'status_changed_at']);
            $table->index(['user_id', 'created_at']);
        });

        // The latest recorded move, or else the creation. History entries with
        // no previous status are not moves.
        DB::table('leads')->update([
            'status_changed_at' => DB::raw('COALESCE((SELECT MAX(changed_at) FROM lead_status_changes WHERE lead_status_changes.lead_id = leads.id AND from_status IS NOT NULL), created_at)'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status', 'status_changed_at']);
            $table->dropIndex(['user_id', 'created_at']);
            $table->dropColumn('status_changed_at');
        });
    }
};
