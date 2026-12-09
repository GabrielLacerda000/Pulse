<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\Scopes\ConversationOwnerScope;
use App\Models\User;

/**
 * Second line of defence behind {@see ConversationOwnerScope}.
 */
class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function update(User $user, Conversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function reply(User $user, Conversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }
}
