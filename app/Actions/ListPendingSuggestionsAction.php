<?php

namespace App\Actions;

use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * A User's drafts waiting for approval, the longest waiting first.
 */
final class ListPendingSuggestionsAction
{
    /**
     * @return Collection<int, Suggestion>
     */
    public function execute(int $userId): Collection
    {
        return Suggestion::query()
            ->whereHas('conversation', fn (Builder $query) => $query->where('user_id', $userId))
            ->with(['conversation:id,lead_id,phone,last_message_at', 'conversation.lead:id,company_name'])
            ->oldest()
            ->oldest('id')
            ->get();
    }
}
