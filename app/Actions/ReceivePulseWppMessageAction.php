<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Data\MessageData;
use App\Data\PulseWppMessageData;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Jobs\ReplyAsAgentJob;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Files one reported message into its Conversation, once. Must run as the
 * gateway's owner.
 */
final class ReceivePulseWppMessageAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly FindOrCreateConversationAction $findOrCreateConversation,
        private readonly RecordMessageAction $recordMessage,
        private readonly MatchLeadByPhoneAction $matchLead,
        private readonly RegisterLeadReplyAction $registerLeadReply,
        private readonly RecordCadenceContactAction $recordCadenceContact,
        private readonly ConfirmSentMessageAction $confirmSentMessage,
    ) {}

    public function execute(PulseWppMessageData $data): void
    {
        $isKnown = Message::query()
            ->where(fn ($query) => $query
                ->where('whatsapp_message_id', $data->messageId)
                ->orWhere('webhook_event_id', $data->eventId))
            ->exists();

        if ($isKnown) {
            // Unless it settles a send whose outcome was unknown.
            $confirmed = $data->direction === MessageDirection::OUTBOUND
                ? $this->confirmSentMessage->execute($data->messageId, $data->eventId)
                : null;

            if ($confirmed !== null) {
                $this->logEvent('whatsapp.webhook.send_confirmed', [
                    'conversation_id' => $confirmed->conversation_id,
                    'message_id' => $confirmed->id,
                ]);

                return;
            }

            $this->logEvent('whatsapp.webhook.duplicate', ['event_id' => $data->eventId]);

            return;
        }

        [$conversation, $message] = DB::transaction(function () use ($data): array {
            $conversation = $this->findOrCreateConversation->execute($data->phone);

            $this->linkLead($conversation, $data->phone);

            $message = $this->recordMessage->execute($conversation, new MessageData(
                whatsapp_message_id: $data->messageId,
                direction: $data->direction,
                type: $data->type,
                content: $data->text,
                sent_at: $data->timestamp,
                author: $this->authorOf($data),
                webhook_event_id: $data->eventId,
            ));

            $this->updateCadence($conversation, $message);
            $this->dropStaleSuggestion($conversation, $message);
            $this->markReadIfAnswered($conversation, $message);
            $this->queueAgentReply($conversation, $message);

            return [$conversation, $message];
        });

        $this->logEvent('whatsapp.webhook.message_recorded', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'direction' => $data->direction->value,
            'type' => $data->type->value,
        ]);
    }

    /**
     * A draft no longer fits once the Lead writes again or the User answers
     * from the phone.
     */
    private function dropStaleSuggestion(Conversation $conversation, Message $message): void
    {
        if (! $message->wasRecentlyCreated) {
            return;
        }

        if ($message->direction === MessageDirection::INBOUND) {
            $conversation->supersedeSuggestion();
        } elseif ($message->author === MessageAuthor::USER) {
            $conversation->suggestion()->delete();
        }
    }

    private function markReadIfAnswered(Conversation $conversation, Message $message): void
    {
        if ($message->wasRecentlyCreated && $message->author === MessageAuthor::USER) {
            $conversation->markReadByPhoneReply($message);
        }
    }

    /**
     * The Agent is never called inside the webhook request. Each message queues
     * a job, and only the latest one's acts.
     */
    private function queueAgentReply(Conversation $conversation, Message $message): void
    {
        if ($message->direction !== MessageDirection::INBOUND || ! $message->wasRecentlyCreated) {
            return;
        }

        $setting = $conversation->user()->firstOrFail()->agentSetting()->firstOrNew();

        ReplyAsAgentJob::dispatch($conversation->id, $message->id)->delay($setting->reply_delay_seconds);
    }

    private function linkLead(Conversation $conversation, string $phone): void
    {
        $lead = $this->matchLead->execute($phone, $conversation->lead_id);

        if ($lead !== null) {
            $conversation->update(['lead_id' => $lead->id]);
        }
    }

    /**
     * An inbound message is a reply. One typed on the phone is only a contact;
     * Pulse's own echoes are left to the sending code.
     */
    private function updateCadence(Conversation $conversation, Message $message): void
    {
        if ($message->direction === MessageDirection::INBOUND) {
            $this->registerLeadReply->execute($conversation);

            return;
        }

        if ($message->author !== MessageAuthor::USER) {
            return;
        }

        $lead = $conversation->lead()->first();

        if ($lead !== null) {
            $this->recordCadenceContact->execute($lead, $message->sent_at);
        }
    }

    /**
     * An outbound message typed on the phone is the user's own. One sent
     * through the gateway API is Pulse's echo, whose author is for the
     * sending code to set.
     */
    private function authorOf(PulseWppMessageData $data): ?MessageAuthor
    {
        if ($data->direction === MessageDirection::OUTBOUND && $data->origin === MessageOrigin::PHONE) {
            return MessageAuthor::USER;
        }

        return null;
    }
}
