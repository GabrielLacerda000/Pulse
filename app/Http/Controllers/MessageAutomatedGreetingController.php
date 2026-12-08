<?php

namespace App\Http\Controllers;

use App\Actions\MarkAsAutomatedGreetingAction;
use App\Actions\RegisterLeadReplyAction;
use App\Enums\MessageDirection;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\RedirectResponse;

/**
 * The User's correction of what was, or was not, taken for an automated
 * greeting.
 */
class MessageAutomatedGreetingController extends Controller
{
    /**
     * The message is an automated greeting, not a reply.
     */
    public function update(Conversation $conversation, Message $message, MarkAsAutomatedGreetingAction $action): RedirectResponse
    {
        $this->authorize('update', $conversation);
        abort_unless($message->direction === MessageDirection::INBOUND, 404);

        $action->execute($conversation, $message->newCollection([$message]));

        return back();
    }

    /**
     * The message is a reply after all.
     */
    public function destroy(Conversation $conversation, Message $message, RegisterLeadReplyAction $registerReply): RedirectResponse
    {
        $this->authorize('update', $conversation);

        if ($message->is_automated_greeting) {
            $message->update(['is_automated_greeting' => false]);
            $registerReply->execute($conversation);
        }

        return back();
    }
}
