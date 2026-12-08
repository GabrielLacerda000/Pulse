<?php

namespace App\Actions;

use App\Models\Conversation;
use App\Models\Message;

/**
 * The User says a message taken for an automated greeting is a reply after all.
 * Must run as the Conversation's owner.
 */
final class UnmarkAutomatedGreetingAction
{
    public function __construct(private readonly RegisterLeadReplyAction $registerLeadReply) {}

    public function execute(Conversation $conversation, Message $message): void
    {
        if (! $message->is_automated_greeting) {
            return;
        }

        $message->update(['is_automated_greeting' => false]);
        $this->registerLeadReply->execute($conversation);
    }
}
