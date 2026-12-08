<?php

namespace App\Actions;

use App\Enums\CampaignRecipientStatus;
use App\Enums\MessageStatus;
use App\Models\CampaignRecipient;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the authenticated user's Lead behind a number. Stored Lead phones are
 * free text, so they are normalized here rather than compared in SQL.
 */
final class MatchLeadByPhoneAction
{
    public function __construct(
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
        $candidates = $this->all($phone, ['id', 'phone']);

        if ($candidates->count() < 2) {
            return $candidates->first();
        }

        return $candidates->firstWhere('id', $this->lastMessagedId($candidates->modelKeys()))
            ?? $candidates->firstWhere('id', $currentLeadId)
            ?? $candidates->first();
    }

    /**
     * Every Lead sharing the number, the newest first.
     *
     * @param  string  $phone  Digits only, with country code.
     * @param  list<string>  $columns
     * @return Collection<int, Lead>
     */
    public function all(string $phone, array $columns = ['*']): Collection
    {
        $variants = $this->phoneVariants->execute($phone);

        return Lead::query()
            ->whereNotNull('phone')
            ->orderByDesc('id')
            ->get($columns)
            ->filter(fn (Lead $lead): bool => in_array($lead->internationalPhone(), $variants, true));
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
}
