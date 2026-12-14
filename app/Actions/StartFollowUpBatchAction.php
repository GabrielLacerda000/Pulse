<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Data\DueFollowUpData;
use App\Data\FollowUpBatchData;
use App\Enums\FollowUpBatchStatus;
use App\Exceptions\FollowUpBatchBlockedException;
use App\Jobs\SendFollowUpJob;
use App\Models\FollowUpBatch;
use App\Services\PulseWppClient;
use App\Services\SendGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Starts sending the chosen due Follow-ups. Only the first job is dispatched:
 * each one dispatches the next (see SendFollowUpJob). Must run as the owner.
 */
final class StartFollowUpBatchAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly SendGuard $guard,
        private readonly PulseWppClient $client,
        private readonly ListDueFollowUpsAction $listDueFollowUps,
    ) {}

    /**
     * Chosen Leads that are not due are left out.
     *
     * @throws FollowUpBatchBlockedException
     */
    public function execute(FollowUpBatchData $data): FollowUpBatch
    {
        $userId = (int) Auth::id();

        $batch = $this->guard->exclusively($userId, function () use ($userId, $data): FollowUpBatch {
            if (! $this->client->ownsConnection($userId)) {
                $this->block($userId, 'not_gateway_owner', __(PulseWppClient::NOT_OWNER_MESSAGE));
            }

            $running = $this->guard->running($userId);

            if ($running !== null) {
                $this->block($userId, 'concurrent_run', $running->blockedMessage());
            }

            if (! $this->client->isConnected()) {
                $this->block($userId, 'whatsapp_disconnected', __('Conecte o WhatsApp antes de enviar os follow-ups.'));
            }

            $chosen = array_map(intval(...), $data->lead_ids);
            $due = $this->listDueFollowUps->execute($userId)
                ->filter(fn (DueFollowUpData $followUp): bool => in_array($followUp->lead_id, $chosen, true));

            if ($due->isEmpty()) {
                $this->block($userId, 'nothing_due', __('Nenhum dos follow-ups selecionados está pendente.'));
            }

            return DB::transaction(function () use ($data, $due): FollowUpBatch {
                $batch = FollowUpBatch::query()->create([
                    'status' => FollowUpBatchStatus::RUNNING,
                    'delay_min_seconds' => $data->delay_min_seconds,
                    'delay_max_seconds' => $data->delay_max_seconds,
                    'is_automatic' => $data->is_automatic,
                ]);

                $batch->followUps()->createMany($due->map(fn (DueFollowUpData $followUp): array => [
                    'lead_id' => $followUp->lead_id,
                    'company_name' => $followUp->company_name,
                    'phone' => $followUp->phone,
                    'step' => $followUp->step,
                    'due_on' => $followUp->due_on,
                    'content' => $followUp->content,
                ])->values()->all());

                return $batch;
            });
        });

        $this->logEvent('follow_up.batch.started', [
            'user_id' => $userId,
            'follow_up_batch_id' => $batch->id,
            'total' => $batch->followUps()->count(),
        ]);

        SendFollowUpJob::dispatch($batch->followUps()->orderBy('id')->firstOrFail());

        return $batch;
    }

    private function block(int $userId, string $reason, string $message): never
    {
        $this->logEvent('follow_up.batch.start_blocked', ['user_id' => $userId, 'reason' => $reason], 'notice');

        throw new FollowUpBatchBlockedException($message);
    }
}
