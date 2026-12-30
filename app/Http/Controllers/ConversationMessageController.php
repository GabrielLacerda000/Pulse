<?php

namespace App\Http\Controllers;

use App\Actions\SendConversationMessageAction;
use App\Enums\MessageAuthor;
use App\Http\Requests\StoreConversationMessageRequest;
use App\Models\Conversation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

class ConversationMessageController extends Controller
{
    /**
     * Send the user's reply. A failed or unconfirmed send shows on the message
     * itself. A request repeating one already taken is ignored.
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

        $latestMessageId = (int) $conversation->messages()->max('id');

        try {
            $message = $action->execute($conversation, $request->string('content')->toString(), MessageAuthor::USER);
        } catch (Throwable $exception) {
            // With a reply recorded the gateway may have been called, so the
            // identifier is kept: only what certainly was not sent is tried again.
            $isRecorded = $conversation->messages()
                ->where('author', MessageAuthor::USER)
                ->where('id', '>', $latestMessageId)
                ->exists();

            if ($submission !== null && ! $isRecorded) {
                Cache::forget($submission);
            }

            throw $exception;
        }

        // One that was not recorded was not sent. As an error on the field the
        // text stays in it, and sending it again must not count as a repeat.
        if (! $message->exists) {
            if ($submission !== null) {
                Cache::forget($submission);
            }

            throw ValidationException::withMessages(['content' => __('Não foi possível enviar a mensagem.')]);
        }

        return back();
    }
}
