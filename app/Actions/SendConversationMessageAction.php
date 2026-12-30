<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\ResponseMode;
use App\Jobs\ApplyInterruptedSendJob;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Sends a message in an existing Conversation and records the outcome: a failed
 * or unconfirmed send is kept on the message instead of being thrown. Must run
 * as the Conversation's owner.
 *
 * A message that cannot be recorded is not sent, and is returned unsaved
 * (`exists` is false) as failed.
 */
final class SendConversationMessageAction
{
    use LogsStructuredEvents, RetriesOnDatabaseLock;

    public function __construct(
        private readonly MatchLeadByPhoneAction $matchLead,
        private readonly RecordSendAttemptAction $recordAttempt,
        private readonly DeliverSendAttemptAction $deliverAttempt,
    ) {}

    public function execute(Conversation $conversation, string $content, MessageAuthor $author): Message
    {
        // The number may have become a Lead after its last message.
        $lead = $conversation->lead ?? $this->matchLead->execute($conversation->phone)?->refresh();

        // Before sending, so an Agent answer in the making is dropped.
        if ($author === MessageAuthor::USER) {
            $this->retryOnDatabaseLock(function () use ($conversation): void {
                $conversation->update(['response_mode' => ResponseMode::MANUAL]);
                $conversation->suggestion()->delete();
            });
        }

        try {
            $message = $this->record($conversation, $content, $author, $lead);
        } catch (PDOException $exception) {
            // The exception itself is not logged: it carries message content (ADR 0005).
            $this->logEvent('conversation.message.record_failed', [
                'user_id' => $conversation->user_id,
                'conversation_id' => $conversation->id,
                'sql_state' => $exception->getCode(),
            ], 'error');

            return new Message([
                'conversation_id' => $conversation->id,
                'author' => $author,
                'status' => MessageStatus::FAILED,
            ]);
        }

        return $this->deliverAttempt->execute($conversation, $message);
    }

    /**
     * With what moves the Lead on should this die while sending, so neither is
     * kept without the other.
     */
    private function record(Conversation $conversation, string $content, MessageAuthor $author, ?Lead $lead): Message
    {
        return $this->retryOnDatabaseLock(fn (): Message => DB::transaction(function () use ($conversation, $content, $author, $lead): Message {
            $message = $this->recordAttempt->execute($conversation, $content, $author, $lead);

            if ($message->lead_id !== null) {
                ApplyInterruptedSendJob::dispatch($conversation->id, $message->id)
                    ->delay(now()->addMinutes(ApplyInterruptedSendJob::DELAY_MINUTES));
            }

            return $message;
        }));
    }
}
