<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies to a message Pulse has just sent to a Lead. The first one puts the
 * Lead in the Cadence; later ones only count as contacts. Must run as the
 * Lead's owner.
 */
final class EnterCadenceAction
{
    use LogsStructuredEvents;

    public function __construct(private readonly RecordCadenceContactAction $recordContact) {}

    public function execute(Lead $lead, Conversation $conversation, Message $message): void
    {
        $this->enterIfFirstMessage($lead, $conversation, $message);

        $this->recordContact->execute($lead, $message->sent_at);
    }

    private function enterIfFirstMessage(Lead $lead, Conversation $conversation, Message $message): void
    {
        if (! $lead->status->precedesConversation() || $lead->isOptedOut()) {
            return;
        }

        if (LeadCadence::query()->where('lead_id', $lead->id)->exists() || $this->wasMessagedBefore($lead, $message)) {
            return;
        }

        // One that already wrote is recorded as such, so it is never chased.
        $hasReplied = $conversation->messages()->replies()->exists();

        $cadence = LeadCadence::query()->createOrFirst(['lead_id' => $lead->id], [
            'status' => $hasReplied ? CadenceStatus::REPLIED : CadenceStatus::ACTIVE,
            'ended_at' => $hasReplied ? now() : null,
        ]);

        $this->logEvent('cadence.lead.entered', [
            'user_id' => $lead->user_id,
            'lead_id' => $lead->id,
            'status' => $cadence->status->value,
        ]);
    }

    private function wasMessagedBefore(Lead $lead, Message $message): bool
    {
        $inHistory = Message::query()
            ->where('lead_id', $lead->id)
            ->countedAsSent()
            ->whereKeyNot($message->id)
            ->exists();

        if ($inHistory) {
            return true;
        }

        // Other than the recipient this message is the attempt of.
        return CampaignRecipient::query()
            ->where('lead_id', $lead->id)
            ->whereIn('status', CampaignRecipientStatus::countingAsSent())
            ->where(fn (Builder $query) => $query
                ->whereNull('message_id')
                ->orWhere('message_id', '!=', $message->id))
            ->exists();
    }
}
