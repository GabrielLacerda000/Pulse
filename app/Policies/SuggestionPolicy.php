<?php

namespace App\Policies;

use App\Models\Scopes\SuggestionOwnerScope;
use App\Models\Suggestion;
use App\Models\User;

/**
 * Second line of defence behind {@see SuggestionOwnerScope}.
 */
class SuggestionPolicy
{
    public function update(User $user, Suggestion $suggestion): bool
    {
        return $this->owns($user, $suggestion);
    }

    public function delete(User $user, Suggestion $suggestion): bool
    {
        return $this->owns($user, $suggestion);
    }

    private function owns(User $user, Suggestion $suggestion): bool
    {
        return $suggestion->conversation()->withoutGlobalScopes()->where('user_id', $user->id)->exists();
    }
}
