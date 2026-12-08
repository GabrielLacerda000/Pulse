<?php

namespace App\Actions;

use App\Enums\MessageAuthor;
use App\Models\Message;
use App\Models\Suggestion;

/**
 * Sends a draft the User approved, edited or not. It stays the Agent's message:
 * one authored by the User would make the Conversation manual.
 */
final class ApproveSuggestionAction
{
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

        return $this->sendMessage->execute($conversation, $content, MessageAuthor::AGENT);
    }
}
