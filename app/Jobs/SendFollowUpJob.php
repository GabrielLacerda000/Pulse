<?php

namespace App\Jobs;

use App\Actions\AdvanceCadenceAction;
use App\Actions\FindOrCreateConversationAction;
use App\Actions\MarkLeadAsContactedAction;
use App\Actions\RecordOutboundMessageAction;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Concerns\RunsAsOwner;
use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\MessageAuthor;
use App\Enums\PulseWppErrorCode;
use App\Exceptions\PulseWppException;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\OptOut;
use App\Services\PulseWppClient;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sends one Follow-up of a batch and dispatches the next after a random delay,
 * following SendCampaignRecipientJob (ADR 0006): atomic pending -> processing
 * claim, and failed() resolving its own Follow-up so the run is not stranded.
 *
 * Eligibility is checked again at send time, since a batch can take hours: a
 * Lead that is no longer due (it replied, left the Cadence...) is skipped. An
 * automatic batch also stops when its window closes or its daily limit is
 * reached, leaving the rest due.
 */
final class SendFollowUpJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, LogsStructuredEvents, Queueable, RetriesOnDatabaseLock, RunsAsOwner, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    private const int MAX_REQUEUES = 3;

    public int $requeueCount = 0;

    public function __construct(public readonly FollowUp $followUp, int $requeueCount = 0)
    {
        $this->requeueCount = $requeueCount;
    }

    public function handle(PulseWppClient $client): void
    {
        $this->runAsOwner($this->ownerId(), fn () => $this->send($client));
    }

    public function failed(?Throwable $exception): void
    {
        $this->runAsOwner($this->ownerId(), fn () => $this->resolveFailure($exception));
    }

    /**
     * Read without the owner scope, since it is what decides who to run as.
     */
    private function ownerId(): int
    {
        return (int) $this->retryOnDatabaseLock(fn () => FollowUpBatch::withoutGlobalScopes()
            ->whereKey($this->followUp->follow_up_batch_id)
            ->value('user_id'));
    }

    private function send(PulseWppClient $client): void
    {
        $claimed = FollowUp::query()
            ->whereKey($this->followUp->id)
            ->where('status', FollowUpStatus::PENDING)
            ->update(['status' => FollowUpStatus::PROCESSING]);

        if ($claimed === 0) {
            $this->logEvent('follow_up.claim_missed', $this->logContext());

            return;
        }

        $batch = $this->followUp->batch;
        $automation = $batch->is_automatic ? FollowUpSetting::forUser($batch->user_id) : null;

        if ($automation !== null && ($reason = $this->automaticStopReason($automation, $batch->user_id)) !== null) {
            $this->stopAutomaticBatch($reason);

            return;
        }

        $lead = $this->followUp->lead()->first();

        if ($lead === null || ! $this->isStillDue($lead, $automation)) {
            $this->recordOutcome(['status' => FollowUpStatus::SKIPPED]);
            $this->logEvent('follow_up.skipped', $this->logContext());
            $this->dispatchNextOrFinalize();

            return;
        }

        $sentAt = now()->toImmutable();

        try {
            $whatsappMessageId = $client->sendMessage($this->followUp->phone, $this->followUp->content)->messageId;
        } catch (PulseWppException $exception) {
            $this->handleRejected($lead, $exception->errorCode, $sentAt);

            return;
        }

        $this->handleSent($lead, $whatsappMessageId, $sentAt);
    }

    private function handleSent(Lead $lead, string $whatsappMessageId, CarbonImmutable $sentAt): void
    {
        $this->recordOutcome(['status' => FollowUpStatus::SENT, 'sent_at' => now()]);
        $this->logEvent('follow_up.sent', $this->logContext());

        // First of the writes: a Lead left due would be sent the same step again.
        $this->writeSafely('follow_up.cadence_write_failed', fn () => app(AdvanceCadenceAction::class)->execute($lead));
        $this->recordInConversation($lead, $whatsappMessageId, $sentAt);
        $this->writeSafely('follow_up.lead_status_write_failed', fn () => app(MarkLeadAsContactedAction::class)->execute($lead));

        $this->dispatchNextOrFinalize();
    }

    private function handleRejected(Lead $lead, PulseWppErrorCode $errorCode, CarbonImmutable $sentAt): void
    {
        $this->recordOutcome(['status' => FollowUpStatus::FAILED, 'error_code' => $errorCode]);
        $this->logEvent('follow_up.failed', [...$this->logContext(), 'error_code' => $errorCode], 'warning');
        $this->recordInConversation($lead, null, $sentAt, $errorCode);

        if ($errorCode === PulseWppErrorCode::WHATSAPP_AUTH_REQUIRED) {
            $this->abortForAuthRequired($errorCode);

            return;
        }

        $this->dispatchNextOrFinalize();
    }

    /**
     * @param  FollowUpSetting|null  $automation  Null for a batch the User started.
     */
    private function isStillDue(Lead $lead, ?FollowUpSetting $automation): bool
    {
        $cadence = LeadCadence::query()
            ->due()
            ->where('lead_id', $lead->id)
            ->where('steps_sent', $this->followUp->step)
            ->first();

        return $cadence !== null
            && $lead->canBeFollowedUp()
            // The batch's number, in case the Lead's was changed since.
            && ! OptOut::covers($lead->user_id, $this->followUp->phone)
            && ($automation === null || $automation->covers($cadence));
    }

    private function automaticStopReason(FollowUpSetting $automation, int $userId): ?string
    {
        if (! $automation->isWindowOpen(now()->toImmutable())) {
            return 'window_closed';
        }

        if (FollowUp::query()->sentToday($userId)->count() >= $automation->daily_limit) {
            return 'daily_limit';
        }

        return null;
    }

    /**
     * Skips this Follow-up and the ones after it, which stay due.
     */
    private function stopAutomaticBatch(string $reason): void
    {
        $this->logEvent('follow_up.batch.automatic_stopped', [...$this->batchLogContext($this->followUp->batch), 'reason' => $reason]);

        $this->followUp->batch->followUps()
            ->whereIn('status', [FollowUpStatus::PENDING, FollowUpStatus::PROCESSING])
            ->update(['status' => FollowUpStatus::SKIPPED]);

        $this->dispatchNextOrFinalize();
    }

    /**
     * The ones never attempted are skipped, so they stay due, and the batch is
     * left without completed_at since it did not finish.
     */
    private function abortForAuthRequired(PulseWppErrorCode $errorCode): void
    {
        $batch = $this->followUp->batch;

        $batch->followUps()
            ->where('status', FollowUpStatus::PENDING)
            ->update(['status' => FollowUpStatus::SKIPPED, 'error_code' => $errorCode]);

        $batch->update(['status' => FollowUpBatchStatus::FAILED]);

        $this->logEvent('follow_up.batch.aborted_auth_required', $this->batchLogContext($batch), 'warning');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordOutcome(array $attributes): void
    {
        $this->writeSafely('follow_up.outcome_write_failed', fn () => $this->followUp->update($attributes));
    }

    private function recordInConversation(Lead $lead, ?string $whatsappMessageId, CarbonImmutable $sentAt, ?PulseWppErrorCode $errorCode = null): void
    {
        $this->writeSafely('follow_up.conversation_write_failed', fn () => app(RecordOutboundMessageAction::class)->execute(
            app(FindOrCreateConversationAction::class)->execute($this->followUp->phone),
            $this->followUp->content,
            MessageAuthor::FOLLOW_UP,
            $whatsappMessageId,
            $sentAt,
            $lead,
            $errorCode,
        ));
    }

    /**
     * A failed write is logged and swallowed so the run continues. Only the
     * exception's class is logged: its message can carry the message content.
     *
     * @param  Closure(): mixed  $write
     */
    private function writeSafely(string $failureEvent, Closure $write): void
    {
        try {
            $this->retryOnDatabaseLock($write);
        } catch (Throwable $exception) {
            $this->logEvent($failureEvent, [...$this->logContext(), 'exception_class' => $exception::class], 'error');
        }
    }

    private function dispatchNextOrFinalize(): void
    {
        $batch = $this->followUp->batch;
        $next = $batch->followUps()->where('status', FollowUpStatus::PENDING)->orderBy('id')->first();

        if ($next === null) {
            $batch->update(['status' => FollowUpBatchStatus::COMPLETED, 'completed_at' => now()]);
            $this->logEvent('follow_up.batch.completed', $this->batchLogContext($batch));

            return;
        }

        self::dispatch($next)->delay($this->randomDelaySeconds($batch));
    }

    private function resolveFailure(?Throwable $exception): void
    {
        $this->logEvent('follow_up.job_failed', [...$this->logContext(), 'exception' => $exception], 'error');

        $updated = FollowUp::query()
            ->whereKey($this->followUp->id)
            ->where('status', FollowUpStatus::PROCESSING)
            ->update(['status' => FollowUpStatus::FAILED, 'error_code' => PulseWppErrorCode::INTERNAL_ERROR]);

        if ($updated === 0) {
            $this->requeueIfNeverClaimed();

            return;
        }

        $lead = $this->followUp->lead()->first();

        if ($lead !== null) {
            $this->recordInConversation($lead, null, now()->toImmutable(), PulseWppErrorCode::INTERNAL_ERROR);
        }

        $this->dispatchNextOrFinalize();
    }

    private function requeueIfNeverClaimed(): void
    {
        $isStillPending = FollowUp::query()
            ->whereKey($this->followUp->id)
            ->where('status', FollowUpStatus::PENDING)
            ->exists();

        $batch = $this->followUp->batch->refresh();

        if (! $isStillPending || $batch->status !== FollowUpBatchStatus::RUNNING) {
            return;
        }

        if ($this->requeueCount >= self::MAX_REQUEUES) {
            $this->logEvent('follow_up.requeue_exhausted', [...$this->logContext(), 'requeue_count' => $this->requeueCount], 'error');

            return;
        }

        $requeueCount = $this->requeueCount + 1;

        try {
            // Block body on purpose: the PendingDispatch must be destructed
            // (and so written to the queue) inside the retried callback.
            $this->retryOnDatabaseLock(function () use ($batch, $requeueCount): void {
                self::dispatch($this->followUp, $requeueCount)->delay($this->randomDelaySeconds($batch));
            });
        } catch (Throwable $exception) {
            $this->logEvent('follow_up.requeue_failed', [...$this->logContext(), 'exception' => $exception], 'error');

            return;
        }

        $this->logEvent('follow_up.requeued', [...$this->logContext(), 'requeue_count' => $requeueCount], 'warning');
    }

    private function randomDelaySeconds(FollowUpBatch $batch): int
    {
        return random_int($batch->delay_min_seconds, $batch->delay_max_seconds);
    }

    /**
     * @return array{follow_up_batch_id: int, user_id: int}
     */
    private function batchLogContext(FollowUpBatch $batch): array
    {
        return ['follow_up_batch_id' => $batch->id, 'user_id' => $batch->user_id];
    }

    /**
     * @return array{follow_up_batch_id: int, user_id: int, follow_up_id: int, lead_id: int|null}
     */
    private function logContext(): array
    {
        return [
            ...$this->batchLogContext($this->followUp->batch),
            'follow_up_id' => $this->followUp->id,
            'lead_id' => $this->followUp->lead_id,
        ];
    }
}
