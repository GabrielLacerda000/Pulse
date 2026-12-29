<?php

namespace App\Actions;

use App\Data\DashboardMetricData;
use App\Enums\DashboardPeriod;
use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Lead;
use App\Models\LeadStatusChange;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The numbers, the daily chart and the funnel of the dashboard. Days are
 * business-timezone days, and the period includes today.
 */
final class BuildDashboardOverviewAction
{
    private const array NEGOTIATING = [LeadStatus::CONVERSATION, LeadStatus::MEETING, LeadStatus::PROPOSAL];

    /**
     * @return array{
     *     metrics: array{total: DashboardMetricData, new: DashboardMetricData, negotiating: DashboardMetricData, conversion: DashboardMetricData},
     *     series: list<array{date: string, new: int, contacted: int}>,
     *     funnel: array{new: int, contacted: int, negotiating: int, won: int}
     * }
     */
    public function execute(int $userId, DashboardPeriod $period): array
    {
        $timezone = (string) config('app.business_timezone');
        $firstDay = now()->toImmutable()->setTimezone($timezone)->startOfDay()->subDays($period->value - 1);
        $start = $firstDay->utc();
        $previousStart = $firstDay->subDays($period->value)->utc();

        $leads = fn (): Builder => Lead::query()->where('user_id', $userId);

        $current = $leads()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $previous = $this->statusesAt($userId, $start);

        // Grouped here: the database does not know the business timezone.
        $createdPerDay = $this->countPerDay(
            $leads()->where('created_at', '>=', $start)->toBase()->pluck('created_at'),
            $timezone,
        );
        $contactedPerDay = $this->countPerDay($this->firstContactsSince($userId, $start), $timezone);

        return [
            'metrics' => [
                'total' => new DashboardMetricData(
                    (int) $current->sum(),
                    $leads()->where('created_at', '<', $start)->count(),
                ),
                'new' => new DashboardMetricData(
                    (int) $createdPerDay->sum(),
                    $leads()->where('created_at', '>=', $previousStart)->where('created_at', '<', $start)->count(),
                ),
                'negotiating' => new DashboardMetricData(
                    $this->negotiating($current),
                    $previous === null ? null : $this->negotiating($previous),
                ),
                'conversion' => new DashboardMetricData(
                    $this->conversionRate($current) ?? 0,
                    $previous === null ? null : $this->conversionRate($previous),
                ),
            ],
            'series' => array_map(function (int $offset) use ($firstDay, $createdPerDay, $contactedPerDay): array {
                $date = $firstDay->addDays($offset)->toDateString();

                return [
                    'date' => $date,
                    'new' => $createdPerDay->get($date, 0),
                    'contacted' => $contactedPerDay->get($date, 0),
                ];
            }, range(0, $period->value - 1)),
            'funnel' => [
                'new' => (int) $current->get(LeadStatus::NEW->value, 0),
                'contacted' => (int) $current->get(LeadStatus::CONTACTED->value, 0),
                'negotiating' => $this->negotiating($current),
                'won' => (int) $current->get(LeadStatus::WON->value, 0),
            ],
        ];
    }

    /**
     * How many Leads stood in each status at that instant, or null when the
     * history started later. Deleted Leads are not counted.
     *
     * @return Collection<string, int>|null
     */
    private function statusesAt(int $userId, CarbonImmutable $instant): ?Collection
    {
        $history = fn (): Builder => LeadStatusChange::query()
            ->whereHas('lead', fn (Builder $query) => $query->where('user_id', $userId));

        $startedAt = $history()->min('changed_at');

        if ($startedAt === null || CarbonImmutable::parse($startedAt)->greaterThan($instant)) {
            return null;
        }

        $latestPerLead = $history()->toBase()
            ->selectRaw('max(id)')
            ->where('changed_at', '<=', $instant)
            ->groupBy('lead_id');

        return LeadStatusChange::query()->toBase()
            ->selectRaw('to_status, count(*) as total')
            ->whereIn('id', $latestPerLead)
            ->groupBy('to_status')
            ->pluck('total', 'to_status');
    }

    /**
     * When each Lead first got a message through Pulse, for those from `$since` on.
     *
     * @return Collection<int, mixed>
     */
    private function firstContactsSince(int $userId, CarbonImmutable $since): Collection
    {
        return Message::query()
            ->whereHas('conversation', fn (Builder $query) => $query->where('user_id', $userId))
            ->whereNotNull('lead_id')
            ->where('direction', MessageDirection::OUTBOUND)
            ->where('status', MessageStatus::SENT)
            ->toBase()
            ->selectRaw('min(sent_at) as first_sent_at')
            ->groupBy('lead_id')
            ->havingRaw('min(sent_at) >= ?', [$since->toDateTimeString()])
            ->pluck('first_sent_at');
    }

    /**
     * @param  Collection<int, mixed>  $instants  As stored, in UTC.
     * @return Collection<string, int>
     */
    private function countPerDay(Collection $instants, string $timezone): Collection
    {
        return $instants->countBy(fn (mixed $instant): string => CarbonImmutable::parse($instant, 'UTC')
            ->setTimezone($timezone)
            ->toDateString());
    }

    /**
     * @param  Collection<string, int>  $statuses
     */
    private function negotiating(Collection $statuses): int
    {
        return (int) collect(self::NEGOTIATING)->sum(fn (LeadStatus $status) => $statuses->get($status->value, 0));
    }

    /**
     * Won Leads as a percentage of all of them.
     *
     * @param  Collection<string, int>  $statuses
     */
    private function conversionRate(Collection $statuses): ?float
    {
        $total = (int) $statuses->sum();

        return $total === 0 ? null : round((int) $statuses->get(LeadStatus::WON->value, 0) / $total * 100, 1);
    }
}
