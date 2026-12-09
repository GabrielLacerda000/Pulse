<?php

namespace App\Actions;

use App\Enums\CampaignRecipientStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\CampaignRecipient;
use App\Models\Lead;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * When a Lead was first and last written to, from what Pulse has on record.
 * Campaigns sent before messages were recorded are only known by their
 * recipients.
 */
final class LeadContactHistoryAction
{
    /**
     * @return array{first: CarbonImmutable|null, last: CarbonImmutable|null}
     */
    public function execute(Lead $lead): array
    {
        $messages = Message::query()
            ->where('direction', MessageDirection::OUTBOUND)
            ->where('status', MessageStatus::SENT)
            // A message typed on the phone names no Lead, only its Conversation does.
            ->where(fn (Builder $query) => $query
                ->where('lead_id', $lead->id)
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('lead_id')
                    ->whereHas('conversation', fn (Builder $query) => $query->where('lead_id', $lead->id))));

        $recipients = CampaignRecipient::query()
            ->where('lead_id', $lead->id)
            ->where('status', CampaignRecipientStatus::SENT);

        $dates = collect([
            (clone $messages)->oldest('sent_at')->first()?->sent_at,
            (clone $messages)->latest('sent_at')->first()?->sent_at,
            (clone $recipients)->oldest('updated_at')->first()?->updated_at,
            (clone $recipients)->latest('updated_at')->first()?->updated_at,
        ])->filter()->map(fn ($date) => CarbonImmutable::instance($date))->sort()->values();

        return ['first' => $dates->first(), 'last' => $dates->last()];
    }
}
