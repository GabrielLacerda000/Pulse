<?php

namespace App\Actions;

use App\Models\Suggestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * A User's drafts waiting for approval, the longest waiting first.
 */
final class ListPendingSuggestionsAction
{
    public function __construct(private readonly PaginateDashboardListAction $paginate) {}

    /**
     * @return LengthAwarePaginator<int, Suggestion>
     */
    public function execute(int $userId): LengthAwarePaginator
    {
        $query = Suggestion::query()
            ->whereHas('conversation', fn (Builder $query) => $query->where('user_id', $userId))
            ->with(['conversation:id,lead_id,phone,last_message_at', 'conversation.lead:id,company_name'])
            ->oldest()
            ->oldest('id');

        return $this->paginate->execute($query, 'suggestions_page');
    }
}
