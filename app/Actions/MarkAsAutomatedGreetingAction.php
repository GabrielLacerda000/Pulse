<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Models\Conversation;
use App\Models\LeadCadence;
use App\Models\Message;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Records that inbound messages came from a business's automation, not from a
 * person. If nothing else the Lead sent is a reply, what
 * {@see RegisterLeadReplyAction} did is taken back: the Cadence continues and
 * the Lead returns to where it was. Must run as the Conversation's owner.
 */
final class MarkAsAutomatedGreetingAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly LoadCadenceStepsAction $loadSteps,
        private readonly UpdateLeadStatusAction $updateLeadStatus,
    ) {}

    /**
     * @param  Collection<int, Message>  $messages  Inbound ones of the Conversation.
     */
    public function execute(Conversation $conversation, Collection $messages): void
    {
        DB::transaction(function () use ($conversation, $messages): void {
            $conversation->messages()
                ->whereKey($messages->modelKeys())
                ->update(['is_automated_greeting' => true]);

            $this->dropDraftAnsweringThem($conversation, $messages);
            $this->resumeCadences($conversation);
            $this->restoreLeadStatus($conversation);
        });
    }

    /**
     * A draft is for the latest the Lead sent: a greeting needs no answer.
     *
     * @param  Collection<int, Message>  $messages
     */
    private function dropDraftAnsweringThem(Conversation $conversation, Collection $messages): void
    {
        $latestInboundId = $conversation->messages()
            ->where('direction', MessageDirection::INBOUND)
            ->max('id');

        if ($messages->contains('id', $latestInboundId)) {
            $conversation->suggestion()->delete();
        }
    }

    private function resumeCadences(Conversation $conversation): void
    {
        $cadences = LeadCadence::query()
            ->with('lead')
            ->whereIn('lead_id', $conversation->messagedLeadIds())
            ->where('status', CadenceStatus::REPLIED)
            ->get();

        foreach ($cadences as $cadence) {
            if (! $cadence->lead?->canBeFollowedUp() || $this->hasReplied($conversation, $cadence)) {
                continue;
            }

            $cadence->status = CadenceStatus::ACTIVE;
            $cadence->ended_at = null;

            // One that was never active has no date to count the days from.
            if ($cadence->step_anchor_on === null && $cadence->first_contact_at !== null) {
                $cadence->step_anchor_on = LeadCadence::businessDate($cadence->first_contact_at);
            }

            $cadence->scheduleNextFollowUp($this->loadSteps->execute($cadence->lead->user_id));
            $cadence->save();

            $this->logEvent('cadence.lead.resumed', [
                'user_id' => $cadence->lead->user_id,
                'lead_id' => $cadence->lead_id,
            ]);
        }
    }

    private function restoreLeadStatus(Conversation $conversation): void
    {
        $lead = $conversation->lead()->first();
        $previous = $conversation->lead_status_before_reply;

        // One the User has moved since stays where it was put.
        if ($previous === null || $lead?->status !== LeadStatus::CONVERSATION) {
            return;
        }

        if ($this->hasReplied($conversation, LeadCadence::query()->where('lead_id', $lead->id)->first())) {
            return;
        }

        $this->updateLeadStatus->execute($lead, $previous);

        $conversation->update(['lead_status_before_reply' => null]);
    }

    private function hasReplied(Conversation $conversation, ?LeadCadence $cadence): bool
    {
        return $conversation->messages()
            ->replies()
            ->where('id', '>', $cadence->resumed_after_message_id ?? 0)
            ->exists();
    }
}
