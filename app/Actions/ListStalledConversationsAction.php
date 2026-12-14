<?php

namespace App\Actions;

use App\Enums\LeadStatus;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * A User's Conversations in which an open Lead has replied and nothing has been
 * said for STALLED_AFTER_DAYS, whoever wrote last. The longest stalled first.
 */
final class ListStalledConversationsAction
{
    public const int STALLED_AFTER_DAYS = 3;

    public function __construct(private readonly PaginateDashboardListAction $paginate) {}

    /**
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function execute(int $userId): LengthAwarePaginator
    {
        $cutoff = now()->subDays(self::STALLED_AFTER_DAYS);

        $query = Conversation::query()
            ->where('user_id', $userId)
            ->whereHas('lead', fn (Builder $query) => $query->whereNotIn('status', [LeadStatus::WON, LeadStatus::LOST]))
            ->whereIn('id', Message::query()->replies()->select('conversation_id'))
            // A rejected send never reached the Lead, so it is not activity.
            ->whereDoesntHave('messages', fn (Builder $query) => $query
                ->where('status', MessageStatus::SENT)
                ->where('sent_at', '>', $cutoff))
            ->with(['lead:id,company_name', 'latestMessage'])
            ->oldest('last_message_at')
            ->oldest('id');

        return $this->paginate->execute($query, 'stalled_page');
    }
}
