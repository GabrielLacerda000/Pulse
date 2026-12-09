<?php

namespace App\Actions;

use App\Models\Conversation;
use Illuminate\Support\Facades\Auth;

/**
 * The authenticated user's Conversation with a number, whichever way the
 * Brazilian ninth digit was written when it was opened.
 */
final class FindOrCreateConversationAction
{
    public function __construct(private readonly BrazilianPhoneVariantsAction $phoneVariants) {}

    /**
     * @param  string  $phone  Digits only, with country code.
     */
    public function execute(string $phone, string $channel = 'whatsapp'): Conversation
    {
        return $this->find($phone, $channel) ?? Conversation::query()->createOrFirst([
            'user_id' => Auth::id(),
            'channel' => $channel,
            'phone' => $phone,
        ]);
    }

    /**
     * @param  string  $phone  Digits only, with country code.
     */
    public function find(string $phone, string $channel = 'whatsapp'): ?Conversation
    {
        return Conversation::query()
            ->where('channel', $channel)
            ->whereIn('phone', $this->phoneVariants->execute($phone))
            ->oldest('id')
            ->first();
    }
}
