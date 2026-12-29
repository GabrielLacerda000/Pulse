<?php

namespace App\Actions;

use App\Data\DashboardActivityData;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The latest things that happened to a User's Leads: created, messaged, replied.
 */
final class ListRecentActivityAction
{
    private const int LIMIT = 5;

    /**
     * Read per source before repeats are dropped, so a run of messages with one
     * Lead does not empty the list.
     */
    private const int SCANNED = 30;

    /**
     * @return list<DashboardActivityData>
     */
    public function execute(int $userId): array
    {
        $created = Lead::query()
            ->where('user_id', $userId)
            ->latest()
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->toBase()
            ->map(fn (Lead $lead): DashboardActivityData => new DashboardActivityData(
                'lead_created',
                $lead->id,
                $lead->company_name,
                $lead->created_at->toIso8601String(),
            ));

        $messages = fn (): Builder => Message::query()
            ->whereHas('conversation', fn (Builder $query) => $query->where('user_id', $userId))
            ->where(fn (Builder $query) => $query
                ->whereNotNull('lead_id')
                ->orWhereHas('conversation.lead'));

        $sent = $messages()
            ->where('direction', MessageDirection::OUTBOUND)
            ->where('status', MessageStatus::SENT);

        return array_values($created
            ->concat($this->fromMessages($sent, 'message_sent'))
            ->concat($this->fromMessages($messages()->replies(), 'reply_received'))
            ->sortByDesc('occurred_at')
            ->take(self::LIMIT)
            ->all());
    }

    /**
     * @param  Builder<Message>  $query
     * @return Collection<int, DashboardActivityData>
     */
    private function fromMessages(Builder $query, string $type): Collection
    {
        return $query
            ->with(['lead', 'conversation.lead'])
            ->latest('sent_at')
            ->latest('id')
            ->limit(self::SCANNED)
            ->get()
            ->toBase()
            ->map(function (Message $message) use ($type): ?DashboardActivityData {
                $lead = $message->lead ?? $message->conversation->lead;

                return $lead === null ? null : new DashboardActivityData(
                    $type,
                    $lead->id,
                    $lead->company_name,
                    $message->sent_at->toIso8601String(),
                );
            })
            ->filter()
            ->unique('lead_id')
            ->take(self::LIMIT);
    }
}
