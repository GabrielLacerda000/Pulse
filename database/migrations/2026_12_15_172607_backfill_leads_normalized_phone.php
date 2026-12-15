<?php

use App\Actions\RenormalizeLeadPhonesAction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app(RenormalizeLeadPhonesAction::class)->execute();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('leads')->update(['normalized_phone' => null]);
    }
};
