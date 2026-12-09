<?php

namespace App\Actions;

use App\Models\CompanyKnowledge;
use App\Models\User;

final class LoadCompanyKnowledgeAction
{
    /**
     * The User's whole Company knowledge as the plain text that goes into the
     * Agent's instructions: what they wrote, then each PDF under its file name.
     * Empty when there is none.
     */
    public function execute(User $user): string
    {
        return $user->companyKnowledge()
            ->orderByRaw('file_name is not null')
            ->orderBy('id')
            ->get()
            ->map(fn (CompanyKnowledge $knowledge): string => $knowledge->file_name === null
                ? $knowledge->content
                : "## {$knowledge->file_name}\n\n{$knowledge->content}")
            ->implode("\n\n");
    }
}
