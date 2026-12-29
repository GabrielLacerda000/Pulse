<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Dates the Leads that already existed by their latest recorded move, or
     * else by their creation. History entries with no previous status are not
     * moves.
     */
    public function up(): void
    {
        DB::table('leads')->update([
            'status_changed_at' => DB::raw('COALESCE((SELECT MAX(changed_at) FROM lead_status_changes WHERE lead_status_changes.lead_id = leads.id AND from_status IS NOT NULL), created_at)'),
        ]);
    }
};
