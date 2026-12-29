<?php

namespace App\Actions;

use App\Data\PipelineCardData;
use App\Enums\LeadStatus;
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
     * @param  array<int, int>  $leadIds
     * @return Collection<int, Message> Keyed by Lead.
     */
    private function latestMessages(array $leadIds): Collection
    {
        return Message::query()
            ->whereIn('lead_id', $leadIds)
            ->whereNotExists(fn (Builder|\Illuminate\Database\Query\Builder $query) => $query
                ->from('messages as later')
                ->whereColumn('later.lead_id', 'messages.lead_id')
                ->whereColumn('later.sent_at', '>', 'messages.sent_at'))
            ->get()
            ->keyBy('lead_id');
    }
}
