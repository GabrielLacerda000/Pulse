<?php

namespace App\Actions;

use App\Enums\CampaignRecipientStatus;
use App\Enums\MessageStatus;
use App\Models\CampaignRecipient;
use App\Models\Lead;
use App\Models\Message;

/**
 * Finds the authenticated user's Lead behind a number. Stored Lead phones are
 * free text, so they are normalized here rather than compared in SQL.
 */
final class MatchLeadByPhoneAction
{
    public function __construct(
        private readonly NormalizePhoneAction $normalizePhone,
        private readonly BrazilianPhoneVariantsAction $phoneVariants,
    ) {}

    /**
     * When several Leads share the number, the most recently messaged one
     * wins; if none was ever messaged, the current one is kept, else the
     * newest.
     *
     * @param  string  $phone  Digits only, with country code.
     */
    public function execute(string $phone, ?int $currentLeadId = null): ?Lead
    {
        $variants = $this->phoneVariants->execute($phone);

        $candidates = Lead::query()
            ->whereNotNull('phone')
            ->orderByDesc('id')
            ->get(['id', 'phone'])
            ->filter(fn (Lead $lead): bool => in_array($this->internationalDigits((string) $lead->phone), $variants, true));

        if ($candidates->count() < 2) {
            return $candidates->first();
        }

        return $candidates->firstWhere('id', $this->lastMessagedId($candidates->modelKeys()))
            ?? $candidates->firstWhere('id', $currentLeadId)
            ?? $candidates->first();
    }

    /**
     * Campaigns sent before messages were recorded are only known by their
     * recipients.
     *
     * @param  array<int, mixed>  $leadIds
     */
    private function lastMessagedId(array $leadIds): mixed
    {
        $lastInHistory = Message::query()
            ->whereIn('lead_id', $leadIds)
            ->where('status', MessageStatus::SENT)
            ->latest('sent_at')
            ->latest('id')
            ->value('lead_id');

        return $lastInHistory ?? CampaignRecipient::query()
            ->whereIn('lead_id', $leadIds)
            ->where('status', CampaignRecipientStatus::SENT)
            ->latest('updated_at')
            ->latest('id')
            ->value('lead_id');
    }

    /**
     * A leading "+" means the country code is already there, which keeps
     * foreign numbers from being read as Brazilian ones.
     */
    private function internationalDigits(string $phone): ?string
    {
        if (str_starts_with(trim($phone), '+')) {
            return preg_replace('/\D+/', '', $phone);
        }

        return $this->normalizePhone->execute($phone);
    }
}
