<?php

namespace App\Actions;

use App\Models\Conversation;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * A User's Conversations with an open Attention request, the longest waiting
 * first.
 */
final class ListConversationsNeedingAttentionAction
{
    public function __construct(private readonly PaginateDashboardListAction $paginate) {}

    /**
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function execute(int $userId): LengthAwarePaginator
    {
        $query = Conversation::query()
            ->where('user_id', $userId)
            ->needingAttention()
            ->with(['lead:id,company_name', 'latestMessage', 'attentionRequest'])
            ->oldest('attention_requested_at')
            ->oldest('id');

        return $this->paginate->execute($query, 'attention_page');
    }
}
