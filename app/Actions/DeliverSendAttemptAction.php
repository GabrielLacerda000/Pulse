<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Enums\MessageStatus;
use App\Exceptions\PulseWppException;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Hands a recorded attempt to the gateway and settles it: sent, failed, or left
 * unconfirmed when the outcome is unknown. Must run as the Conversation's owner.
 *
 * Writes are retried on SQLite's lock (ADR 0004). Nothing is thrown once the
 * gateway was called, since the caller could send again: a write that fails is
 * logged and the message stays unconfirmed, which counts as sent.
 */
final class DeliverSendAttemptAction
{
    use LogsStructuredEvents, RetriesOnDatabaseLock;

    public function __construct(
        private readonly PulseWppClient $client,
        private readonly ApplySentMessageAction $applySentMessage,
    ) {}

    /**
     * @param  Message  $message  From RecordSendAttemptAction.
     * @return Message With the status the attempt ended in.
     */
    public function execute(Conversation $conversation, Message $message): Message
    {
        $status = MessageStatus::SENT;
        $errorCode = null;

        try {
            $this->client->sendMessage($conversation->phone, (string) $message->content, $message->whatsapp_message_id);
        } catch (PulseWppException $exception) {
            $status = $exception->isOutcomeUnknown ? MessageStatus::UNCONFIRMED : MessageStatus::FAILED;
            $errorCode = $exception->isOutcomeUnknown ? null : $exception->errorCode;
        }

        try {
            if ($status !== MessageStatus::UNCONFIRMED) {
                // Only out of unconfirmed: a report may have settled it first.
                $this->retryOnDatabaseLock(fn () => Message::query()
                    ->whereKey($message->id)
                    ->where('status', MessageStatus::UNCONFIRMED)
                    ->update(['status' => $status, 'error_code' => $errorCode]));
            }

            $this->retryOnDatabaseLock(fn () => $message->refresh());
        } catch (PDOException $exception) {
            $this->logWriteFailure('conversation.message.outcome_write_failed', $conversation, $exception);
            $message->fill(['status' => $status, 'error_code' => $errorCode]);
        }

        if ($message->status->countsAsSent()) {
            try {
                $this->retryOnDatabaseLock(fn () => DB::transaction(fn () => $this->applySentMessage->execute($conversation, $message)));
            } catch (PDOException $exception) {
                $this->logWriteFailure('conversation.lead_status_write_failed', $conversation, $exception);
            }
        }

        return $message;
    }

    /**
     * The exception itself is not logged: it carries message content (ADR 0005).
     */
    private function logWriteFailure(string $event, Conversation $conversation, PDOException $exception): void
    {
        $this->logEvent($event, [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'sql_state' => $exception->getCode(),
        ], 'error');
    }
}
