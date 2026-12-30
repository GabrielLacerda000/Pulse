<?php

namespace App\Http\Controllers;

use App\Actions\SendConversationMessageAction;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Http\Requests\StoreConversationMessageRequest;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Throwable;

class ConversationMessageController extends Controller
{
    /**
     * Send the user's reply. A failed send shows on the message itself. A request
     * repeating one already taken is ignored.
     */
    public function store(
        StoreConversationMessageRequest $request,
        Conversation $conversation,
        SendConversationMessageAction $action,
    ): RedirectResponse {
        $submission = $request->filled('submission_id')
            ? 'reply-submission:'.$conversation->id.':'.$request->string('submission_id')
            : null;

        // Atomic, so of two overlapping requests only one gets past.
        if ($submission !== null && ! Cache::add($submission, true, now()->addDay())) {
            return back();
        }

        try {
            $message = $action->execute($conversation, $request->string('content')->toString(), MessageAuthor::USER);
        } catch (Throwable $exception) {
            // The action only throws before calling the gateway, so it may be tried again.
            if ($submission !== null) {
                Cache::forget($submission);
            }

            throw $exception;
        }

        // One that was not recorded has nowhere else to show.
        if (! $message->exists) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $message->status === MessageStatus::SENT
                ? __($action::UNRECORDED_WARNING)
                : __('Não foi possível enviar a mensagem.')]);
        }

        return back();
    }
}
