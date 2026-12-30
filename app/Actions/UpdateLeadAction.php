<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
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
    use LogsStructuredEvents, RetriesOnDatabaseLock;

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
        // The whole transaction is retried: one that read before writing fails at
        // once if another connection wrote in between (ADR 0004).
        $hasLeftNumber = $this->retryOnDatabaseLock(fn (): bool => DB::transaction(function () use ($lead, $attributes, $isPhoneCorrection): bool {
            // A rolled back attempt leaves the instance ahead of the database.
            $lead->refresh();

            $oldPhones = $this->abandonedPhones($lead, $attributes);

            if ($oldPhones === []) {
                $lead->update($attributes);
            } elseif ($isPhoneCorrection) {
                $this->correctPhone->execute($lead, $attributes, $oldPhones);
            } else {
                $lead->update($attributes);
                $this->changeNumber->execute($lead, $oldPhones);
            }

            return $oldPhones !== [];
        }));

        if ($hasLeftNumber) {
            $this->logEvent($isPhoneCorrection ? 'lead.phone.corrected' : 'lead.phone.changed', [
                'user_id' => $lead->user_id,
                'lead_id' => $lead->id,
            ]);
        }
    }

    /**
     * Every form of the number the Lead is leaving, or none when the edit keeps
     * it, however it is written.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function abandonedPhones(Lead $lead, array $attributes): array
    {
        $old = $lead->normalized_phone;

        if ($old === null || ! array_key_exists('phone', $attributes)) {
            return [];
        }

        $variants = $this->phoneVariants->execute($old);

        return in_array($this->normalizePhone->execute($attributes['phone']), $variants, true) ? [] : $variants;
    }
}
