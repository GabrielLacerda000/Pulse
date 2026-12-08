<?php

namespace App\Actions;

use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PulseWppErrorCode;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Files a message Pulse tried to send into its Conversation, whether or not the
 * gateway's echo got there first. Every outbound path goes through here.
 */
final class RecordOutboundMessageAction
{
    public function __construct(
        private readonly RecordMessageAction $recordMessage,
        private readonly EnterCadenceAction $enterCadence,
    ) {}

    /**
     * @param  string|null  $whatsappMessageId  Null when the send failed.
     * @param  Lead|null  $lead  The Lead it was sent to, if the number is one.
     */
    public function execute(
        Conversation $conversation,
        string $content,
        MessageAuthor $author,
        ?string $whatsappMessageId,
        ?Lead $lead = null,
        ?PulseWppErrorCode $errorCode = null,
    ): Message {
        // What only the sender knows, so an echo already stored lacks it.
        $sender = [
            'author' => $author,
            'lead_id' => $lead?->id,
            'status' => $errorCode === null ? MessageStatus::SENT : MessageStatus::FAILED,
            'error_code' => $errorCode,
        ];

        return DB::transaction(function () use ($conversation, $content, $whatsappMessageId, $lead, $sender): Message {
            $message = $this->recordMessage->execute($conversation, [
                ...$sender,
                'whatsapp_message_id' => $whatsappMessageId,
                'direction' => MessageDirection::OUTBOUND,
                'type' => MessageType::TEXT,
                'content' => $content,
                'sent_at' => now(),
            ]);

            if (! $message->wasRecentlyCreated) {
                $message->update($sender);
            }

            if ($lead !== null) {
                $conversation->update(['lead_id' => $lead->id]);

                if ($message->status === MessageStatus::SENT) {
                    $this->enterCadence->execute($lead, $conversation, $message);
                }
            }

            return $message;
        });
    }
}
