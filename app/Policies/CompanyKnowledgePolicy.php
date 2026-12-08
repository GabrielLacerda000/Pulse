<?php

namespace App\Policies;

use App\Models\CompanyKnowledge;
use App\Models\Scopes\CompanyKnowledgeOwnerScope;
use App\Models\User;

/**
 * Second line of defence behind {@see CompanyKnowledgeOwnerScope}.
 */
class CompanyKnowledgePolicy
{
    public function delete(User $user, CompanyKnowledge $companyKnowledge): bool
    {
        return $companyKnowledge->user_id === $user->id;
    }
}
