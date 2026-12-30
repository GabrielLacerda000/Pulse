<?php

namespace App\Actions;

use App\Concerns\RetriesOnDatabaseLock;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\OptOut;
use App\Models\Suggestion;

/**
 * Sends a draft the User approved, edited or not. It stays the Agent's message:
 * one authored by the User would make the Conversation manual. A draft whose
 * send fails comes back, so the text is not lost;
 * one whose send is unconfirmed does not, so it is not sent twice.
 */
final class ApproveSuggestionAction
{
    use RetriesOnDatabaseLock;

    public function __construct(private readonly SendConversationMessageAction $sendMessage) {}

    /**
     * @return Message|null Null when the draft was no longer pending.
     */
    public function execute(Suggestion $suggestion, string $content): ?Message
    {
        $conversation = $suggestion->conversation()->firstOrFail();

        // Removed before sending, so approving twice sends once.
        if (Suggestion::query()->whereKey($suggestion->id)->delete() === 0) {
            return null;
        }

        $latestInboundId = $this->latestInboundId($conversation);

        $message = $this->sendMessage->execute($conversation, $content, MessageAuthor::AGENT);

        // So the Lead is not confirmed to twice.
        if ($suggestion->is_opt_out_confirmation && $message->status->countsAsSent()) {
            OptOut::query()
                ->forPhones($conversation->user_id, $conversation->phone)
                ->update(['confirmed_at' => now()]);
        }

        // Not if the Lead wrote during the send: the draft is stale by then.
        if ($message->status === MessageStatus::FAILED && $this->latestInboundId($conversation) === $latestInboundId) {
            $this->restore($conversation, $suggestion, $content);
        }

        return $message;
    }

    private function latestInboundId(Conversation $conversation): ?int
    {
        return $conversation->messages()->where('direction', MessageDirection::INBOUND)->max('id');
    }

    /**
     * A newer draft, if one was written meanwhile, is kept instead.
     */
    private function restore(Conversation $conversation, Suggestion $suggestion, string $content): void
    {
        $this->retryOnDatabaseLock(fn () => $conversation->suggestion()->firstOrCreate([], [
            'content' => $content,
            'previous_handled_message_id' => $suggestion->previous_handled_message_id,
            'is_opt_out_confirmation' => $suggestion->is_opt_out_confirmation,
        ]));
    }
}
