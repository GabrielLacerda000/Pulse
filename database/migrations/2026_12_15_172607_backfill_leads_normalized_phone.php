<?php

use App\Actions\NormalizePhoneAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $normalizePhone = new NormalizePhoneAction;

        // The query builder, not the model: the owner scope filters nothing here
        // and every User's Leads need the value.
        DB::table('leads')
            ->whereNotNull('phone')
            ->chunkById(500, function ($leads) use ($normalizePhone): void {
                foreach ($leads as $lead) {
                    DB::table('leads')
                        ->where('id', $lead->id)
                        ->update(['normalized_phone' => $normalizePhone->execute($lead->phone)]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('leads')->update(['normalized_phone' => null]);
    }
};
