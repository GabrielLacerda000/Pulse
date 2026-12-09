<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\ResponseMode;
use App\Exceptions\PulseWppException;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Services\PulseWppClient;
use PDOException;

/**
 * Sends a message in an existing Conversation and records the outcome: a
 * rejected send is kept as a failed message instead of being thrown. Must run
 * as the Conversation's owner.
 *
 * Writes are retried on SQLite's lock (ADR 0004). Once the gateway was called
 * nothing is thrown, since the caller could send again: a message that could
 * not be recorded is returned unsaved (`exists` is false).
 */
final class SendConversationMessageAction
{
    use LogsStructuredEvents, RetriesOnDatabaseLock;

    /** For the User, when a message went out and could not be recorded. */
    public const string UNRECORDED_WARNING = 'A mensagem foi enviada, mas não ficou registrada na conversa. Não envie de novo.';

    public function __construct(
        private readonly PulseWppClient $client,
        private readonly MatchLeadByPhoneAction $matchLead,
        private readonly RecordOutboundMessageAction $recordOutboundMessage,
        private readonly MarkLeadAsContactedAction $markLeadAsContacted,
    ) {}

    public function execute(Conversation $conversation, string $content, MessageAuthor $author): Message
    {
        // The number may have become a Lead after its last message.
        $lead = $conversation->lead ?? $this->matchLead->execute($conversation->phone)?->refresh();
        $whatsappMessageId = null;
        $errorCode = null;

        // Before sending, so an Agent answer in the making is dropped.
        if ($author === MessageAuthor::USER) {
            $this->retryOnDatabaseLock(function () use ($conversation): void {
                $conversation->update(['response_mode' => ResponseMode::MANUAL]);
                $conversation->suggestion()->delete();
            });
        }

        $sentAt = now()->toImmutable();

        try {
            $whatsappMessageId = $this->client->sendMessage($conversation->phone, $content)->messageId;
        } catch (PulseWppException $exception) {
            $errorCode = $exception->errorCode;
        }

        try {
            $message = $this->retryOnDatabaseLock(fn (): Message => $this->recordOutboundMessage->execute(
                // Refreshed, as a rolled back attempt leaves the instance ahead of the database.
                $conversation->refresh(), $content, $author, $whatsappMessageId, $sentAt, $lead, $errorCode,
            ));
        } catch (PDOException $exception) {
            $this->logWriteFailure('conversation.message.record_failed', $conversation, $exception);

            return new Message([
                'conversation_id' => $conversation->id,
                'author' => $author,
                'status' => $errorCode === null ? MessageStatus::SENT : MessageStatus::FAILED,
            ]);
        }

        // The Agent never moves Leads through the pipeline.
        if ($lead !== null && $errorCode === null && $author !== MessageAuthor::AGENT) {
            $this->markAsContacted($conversation, $lead);
        }

        return $message;
    }

    private function markAsContacted(Conversation $conversation, Lead $lead): void
    {
        try {
            $this->retryOnDatabaseLock(fn () => $this->markLeadAsContacted->execute($lead));
        } catch (PDOException $exception) {
            $this->logWriteFailure('conversation.lead_status_write_failed', $conversation, $exception);
        }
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
