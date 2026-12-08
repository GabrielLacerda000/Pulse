<?php

namespace App\Policies;

use App\Models\MessageTemplate;
use App\Models\Scopes\MessageTemplateOwnerScope;
use App\Models\User;

/**
 * Second line of defence behind {@see MessageTemplateOwnerScope}.
 */
class MessageTemplatePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, MessageTemplate $messageTemplate): bool
    {
        return $messageTemplate->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, MessageTemplate $messageTemplate): bool
    {
        return $messageTemplate->user_id === $user->id;
    }

    public function delete(User $user, MessageTemplate $messageTemplate): bool
    {
        return $messageTemplate->user_id === $user->id;
    }
}
