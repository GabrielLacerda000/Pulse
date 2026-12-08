<?php

namespace App\Actions;

use App\Enums\MessageAuthor;
use App\Enums\ResponseMode;
use App\Exceptions\PulseWppException;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\PulseWppClient;

/**
 * Sends a message in an existing Conversation and records the outcome: a
 * rejected send is kept as a failed message instead of being thrown. Must run
 * as the Conversation's owner.
 */
final class SendConversationMessageAction
{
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
            $conversation->update(['response_mode' => ResponseMode::MANUAL]);
            $conversation->suggestion()->delete();
        }

        $sentAt = now()->toImmutable();

        try {
            $whatsappMessageId = $this->client->sendMessage($conversation->phone, $content)->messageId;
        } catch (PulseWppException $exception) {
            $errorCode = $exception->errorCode;
        }

        $message = $this->recordOutboundMessage->execute($conversation, $content, $author, $whatsappMessageId, $sentAt, $lead, $errorCode);

        // The Agent never moves Leads through the pipeline.
        if ($lead !== null && $errorCode === null && $author !== MessageAuthor::AGENT) {
            $this->markLeadAsContacted->execute($lead);
        }

        return $message;
    }
}
