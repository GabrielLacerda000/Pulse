<?php

namespace App\Actions;

use App\Data\MessageData;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PulseWppErrorCode;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Files a message a Campaign or Follow-up tried to send into its Conversation,
 * whether or not the gateway's echo got there first. A Conversation's own sends
 * are recorded beforehand instead, see RecordSendAttemptAction.
 */
final class RecordOutboundMessageAction
{
    public function __construct(
        private readonly RecordMessageAction $recordMessage,
        private readonly EnterCadenceAction $enterCadence,
    ) {}

    /**
     * @param  string|null  $whatsappMessageId  Null when the send failed.
     * @param  CarbonImmutable  $sentAt  When the send started, not when the gateway answered: the
     *                                   other side's reply is stamped by WhatsApp and may precede that.
     * @param  Lead|null  $lead  The Lead it was sent to, if the number is one.
     */
    public function execute(
        Conversation $conversation,
        string $content,
        MessageAuthor $author,
        ?string $whatsappMessageId,
        CarbonImmutable $sentAt,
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

        $data = new MessageData(
            whatsapp_message_id: $whatsappMessageId,
            direction: MessageDirection::OUTBOUND,
            type: MessageType::TEXT,
            content: $content,
            sent_at: $sentAt,
            author: $sender['author'],
            lead_id: $sender['lead_id'],
            status: $sender['status'],
            error_code: $sender['error_code'],
        );

        return DB::transaction(function () use ($conversation, $data, $lead, $sender): Message {
            $message = $this->recordMessage->execute($conversation, $data);

            if (! $message->wasRecentlyCreated) {
                $message->update($sender);
            }

            if ($lead !== null) {
                $conversation->update(['lead_id' => $lead->id]);

                if ($message->status->countsAsSent()) {
                    $this->enterCadence->execute($lead, $conversation, $message);
                }
            }

            return $message;
        });
    }
}
