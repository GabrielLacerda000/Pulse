<?php

namespace App\Actions;

use App\Data\PipelineCardData;
use App\Enums\LeadStatus;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The open stages of the pipeline, each with its count and last moved Leads.
 */
final class BuildPipelineSnapshotAction
{
    private const int LEADS_PER_COLUMN = 4;

    /**
     * @return list<array{status: LeadStatus, total: int, leads: list<PipelineCardData>}>
     */
    public function execute(int $userId): array
    {
        $openStatuses = array_values(array_filter(
            LeadStatus::cases(),
            fn (LeadStatus $status): bool => ! $status->isClosed(),
        ));

        return array_map(function (LeadStatus $status) use ($userId): array {
            $query = Lead::query()->where('user_id', $userId)->where('status', $status);
            $total = (clone $query)->count();
            $leads = $query->latest('status_changed_at')->latest('id')->limit(self::LEADS_PER_COLUMN)->get();
            $latestMessages = $this->latestMessages($leads->modelKeys());

            return [
                'status' => $status,
                'total' => $total,
                'leads' => array_values($leads->map(function (Lead $lead) use ($latestMessages): PipelineCardData {
                    $message = $latestMessages->get($lead->id);

                    return new PipelineCardData(
                        id: $lead->id,
                        company_name: $lead->company_name,
                        detail: $lead->category ?? $lead->city,
                        direction: $message?->direction,
                        last_activity_at: ($message->sent_at ?? $lead->created_at)->toIso8601String(),
                    );
                })->all()),
            ];
        }, $openStatuses);
    }

    /**
     * The last message exchanged with each Lead: only what was sent, and no
     * automated greeting. A reply carries no Lead of its own, so it belongs to
     * the one of its Conversation.
     *
     * @param  array<int, int>  $leadIds
     * @return Collection<int, Message> Keyed by Lead.
     */
    private function latestMessages(array $leadIds): Collection
    {
        $lead = 'coalesce(messages.lead_id, conversations.lead_id)';

        $ranked = Message::query()
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('messages.lead_id', $leadIds)
                ->orWhere(fn (Builder $query) => $query
                    ->whereNull('messages.lead_id')
                    ->whereIn('messages.conversation_id', Conversation::query()->whereIn('lead_id', $leadIds)->select('id'))))
            ->where('messages.status', MessageStatus::SENT)
            ->where('messages.is_automated_greeting', false)
            ->toBase()
            ->selectRaw("messages.id, {$lead} as card_lead_id, row_number() over (partition by {$lead} order by messages.sent_at desc, messages.id desc) as position");

        return Message::query()
            ->joinSub($ranked, 'ranked', 'ranked.id', '=', 'messages.id')
            ->where('ranked.position', 1)
            ->get(['messages.*', 'ranked.card_lead_id'])
            ->keyBy('card_lead_id');
    }
}
