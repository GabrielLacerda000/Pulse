<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\Scopes\LeadOwnerScope;
use App\Models\User;

/**
 * Second line of defence behind {@see LeadOwnerScope}.
 */
class LeadPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Lead $lead): bool
    {
        return $lead->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Lead $lead): bool
    {
        return $lead->user_id === $user->id;
    }

    public function delete(User $user, Lead $lead): bool
    {
        return $lead->user_id === $user->id;
    }

    /**
     * Bulk deletion has no single target here; the controller also authorizes
     * `delete` on each Lead it is about to remove.
     */
    public function deleteAny(User $user): bool
    {
        return true;
    }
}
