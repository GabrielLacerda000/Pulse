<?php

namespace App\Actions;

use App\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * Saves what the User edited on a Lead. A changed phone is either a Phone
 * correction or a number change, which treat the old number differently.
 * Conversations with the new number are linked by the model. Must run as the
 * Lead's owner.
 */
final class UpdateLeadAction
{
    public function __construct(
        private readonly NormalizePhoneAction $normalizePhone,
        private readonly BrazilianPhoneVariantsAction $phoneVariants,
        private readonly CorrectLeadPhoneAction $correctPhone,
        private readonly ChangeLeadNumberAction $changeNumber,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $isPhoneCorrection  Read only when the phone changes.
     */
    public function execute(Lead $lead, array $attributes, bool $isPhoneCorrection): void
    {
        DB::transaction(function () use ($lead, $attributes, $isPhoneCorrection): void {
            $oldPhones = $this->abandonedPhones($lead, $attributes);

            if ($oldPhones === []) {
                $lead->update($attributes);
            } elseif ($isPhoneCorrection) {
                $this->correctPhone->execute($lead, $attributes, $oldPhones);
            } else {
                $lead->update($attributes);
                $this->changeNumber->execute($lead, $oldPhones);
            }
        });
    }

    /**
     * Every form of the number the Lead is leaving, or none when the edit keeps
     * it, however it is written.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    private function abandonedPhones(Lead $lead, array $attributes): array
    {
        $old = $lead->normalized_phone;

        if ($old === null || ! array_key_exists('phone', $attributes)) {
            return [];
        }

        $variants = $this->phoneVariants->execute($old);

        return in_array($this->normalizePhone->execute($attributes['phone']), $variants, true) ? [] : $variants;
    }
}
