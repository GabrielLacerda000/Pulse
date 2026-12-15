<?php

namespace App\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Recomputes Lead::$normalized_phone for every Lead of every User, the way a
 * save would. Run it after NormalizePhoneAction's rules change, and by the
 * migration that introduced the column.
 *
 * It uses the query builder rather than the Lead model on purpose: the owner
 * scope would hide every User's Leads but the authenticated one.
 */
final class RenormalizeLeadPhonesAction
{
    public function __construct(private readonly NormalizePhoneAction $normalizePhone) {}

    /**
     * @return int How many Leads had their normalized phone changed.
     */
    public function execute(): int
    {
        $changed = 0;

        DB::table('leads')
            ->select(['id', 'phone', 'normalized_phone'])
            ->chunkById(500, function ($leads) use (&$changed): void {
                foreach ($leads as $lead) {
                    $normalizedPhone = $lead->phone === null ? null : $this->normalizePhone->execute($lead->phone);

                    if ($normalizedPhone === $lead->normalized_phone) {
                        continue;
                    }

                    DB::table('leads')->where('id', $lead->id)->update(['normalized_phone' => $normalizedPhone]);
                    $changed++;
                }
            });

        return $changed;
    }
}
