<?php

namespace App\Actions;

use App\Models\Conversation;
use Illuminate\Database\Eloquent\Collection;

/**
 * A User's Conversations with an open Attention request, the longest waiting
 * first.
 */
final class ListConversationsNeedingAttentionAction
{
    /**
     * @return Collection<int, Conversation>
     */
    public function execute(int $userId): Collection
    {
        return Conversation::query()
            ->where('user_id', $userId)
            ->needingAttention()
            ->with(['lead:id,company_name', 'latestMessage', 'attentionRequest'])
            ->oldest('attention_requested_at')
            ->oldest('id')
            ->get();
    }
}
