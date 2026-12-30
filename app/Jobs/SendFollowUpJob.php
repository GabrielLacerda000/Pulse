<?php

namespace App\Jobs;

use App\Actions\AdvanceCadenceAction;
use App\Actions\ApplySentMessageAction;
use App\Actions\BrazilianPhoneVariantsAction;
use App\Actions\DeliverSendAttemptAction;
use App\Actions\RecordSendAttemptToNumberAction;
use App\Actions\RemoveConversationOpenedForFailedSendAction;
use App\Concerns\DetectsUnconfirmedStreak;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Concerns\RunsAsOwner;
use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\OptOut;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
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
 *
 * The message is recorded and linked before the gateway is called, which is how
 * an interrupted job tells an unconfirmed send from a failed one (ADR 0011).
 */
final class SendFollowUpJob implements ShouldQueue
{
    use DetectsUnconfirmedStreak, Dispatchable, InteractsWithQueue, LogsStructuredEvents, Queueable, RetriesOnDatabaseLock, RunsAsOwner, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    private const int MAX_REQUEUES = 3;

    public int $requeueCount = 0;

    public function __construct(public readonly FollowUp $followUp, int $requeueCount = 0)
    {
        $this->requeueCount = $requeueCount;
    }

    public function handle(): void
    {
        $this->runAsOwner($this->ownerId(), fn () => $this->send());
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

    private function send(): void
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

        try {
            [$conversation, $message] = app(RecordSendAttemptToNumberAction::class)
                ->execute($this->followUp, $this->followUp->content, MessageAuthor::FOLLOW_UP, $lead);
        } catch (Throwable $exception) {
            // The exception itself is not logged: it carries the message content.
            $this->logEvent('follow_up.record_failed', [...$this->logContext(), 'exception_class' => $exception::class], 'error');
            $this->recordFailure(null, PulseWppErrorCode::INTERNAL_ERROR);
            $this->dispatchNextOrFinalize();

            return;
        }

        $message = app(DeliverSendAttemptAction::class)->execute($conversation, $message);

        if ($message->status === MessageStatus::FAILED) {
            $this->handleRejected($message);

            return;
        }

        $this->settleAsCountingAsSent($lead, $message, now()->toImmutable());
        $this->dispatchNextOrFinalize();
    }

    /**
     * For a message that is sent or unconfirmed. In one transaction, so the
     * Cadence advances exactly when the Follow-up leaves processing: it is not
     * safe to repeat, and a Lead left due would be sent the same step again.
     *
     * @param  Lead|null  $lead  Null once it no longer is this Follow-up's.
     */
    private function settleAsCountingAsSent(?Lead $lead, Message $message, CarbonImmutable $sentAt): void
    {
        $status = $message->status === MessageStatus::SENT ? FollowUpStatus::SENT : FollowUpStatus::UNCONFIRMED;

        $this->writeSafely('follow_up.outcome_write_failed', fn () => DB::transaction(function () use ($lead, $status, $sentAt): void {
            $settled = FollowUp::query()
                ->whereKey($this->followUp->id)
                ->where('status', FollowUpStatus::PROCESSING)
                ->update(['status' => $status, 'sent_at' => $sentAt]);

            if ($settled === 0) {
                return;
            }

            // The report may have arrived while the Follow-up was still processing.
            FollowUp::query()->whereKey($this->followUp->id)->reportedSent()->update(['status' => FollowUpStatus::SENT]);

            if ($lead !== null) {
                app(AdvanceCadenceAction::class)->execute($lead);
            }
        }));

        $this->logEvent($status === FollowUpStatus::SENT ? 'follow_up.sent' : 'follow_up.unconfirmed', $this->logContext());
    }

    private function handleRejected(Message $message): void
    {
        $errorCode = $message->error_code ?? PulseWppErrorCode::INTERNAL_ERROR;

        $this->recordFailure($message, $errorCode);
        $this->logEvent('follow_up.failed', [...$this->logContext(), 'error_code' => $errorCode], 'warning');

        if ($errorCode === PulseWppErrorCode::WHATSAPP_AUTH_REQUIRED) {
            $this->abortForAuthRequired($errorCode);

            return;
        }

        $this->dispatchNextOrFinalize();
    }

    private function recordFailure(?Message $message, PulseWppErrorCode $errorCode): void
    {
        $this->recordOutcome(['status' => FollowUpStatus::FAILED, 'error_code' => $errorCode]);

        if ($message !== null) {
            $this->writeSafely('follow_up.conversation_write_failed', fn () => app(RemoveConversationOpenedForFailedSendAction::class)->execute($message));
        }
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
            // Not sent to a number the Lead has left since the batch started.
            && in_array($this->followUp->phone, (new BrazilianPhoneVariantsAction)->execute((string) $lead->whatsapp_phone), true)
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

        if ($next !== null && $this->hasUnconfirmedStreak($batch->followUps()->whereNotIn('status', [
            FollowUpStatus::PENDING,
            FollowUpStatus::PROCESSING,
            FollowUpStatus::SKIPPED,
        ]))) {
            $this->interrupt($batch);

            return;
        }

        if ($next === null) {
            $batch->update(['status' => FollowUpBatchStatus::COMPLETED, 'completed_at' => now()]);
            $this->logEvent('follow_up.batch.completed', $this->batchLogContext($batch));

            return;
        }

        self::dispatch($next)->delay($this->randomDelaySeconds($batch));
    }

    /**
     * As with an expired session, the ones not attempted are skipped, so they
     * stay due.
     */
    private function interrupt(FollowUpBatch $batch): void
    {
        $batch->followUps()
            ->where('status', FollowUpStatus::PENDING)
            ->update(['status' => FollowUpStatus::SKIPPED, 'error_code' => PulseWppErrorCode::SEND_INTERRUPTED]);

        $batch->update(['status' => FollowUpBatchStatus::FAILED]);

        $this->logEvent('follow_up.batch.interrupted_unconfirmed', $this->batchLogContext($batch), 'warning');
    }

    private function resolveFailure(?Throwable $exception): void
    {
        $this->logEvent('follow_up.job_failed', [...$this->logContext(), 'exception' => $exception], 'error');

        $followUp = FollowUp::query()
            ->whereKey($this->followUp->id)
            ->where('status', FollowUpStatus::PROCESSING)
            ->first();

        if ($followUp === null) {
            $this->requeueIfNeverClaimed();

            return;
        }

        $this->resolveInterrupted($followUp);
        $this->dispatchNextOrFinalize();
    }

    /**
     * The message tells whether the gateway may have been called. If so it is
     * not known to have failed, and what a send that counts as sent does is
     * applied, as the job may have died before doing it.
     */
    private function resolveInterrupted(FollowUp $followUp): void
    {
        $message = $followUp->message()->first();

        if ($message === null || $message->status === MessageStatus::FAILED) {
            $this->recordFailure($message, $message->error_code ?? PulseWppErrorCode::INTERNAL_ERROR);

            return;
        }

        $this->writeSafely('follow_up.lead_status_write_failed', fn () => DB::transaction(
            fn () => app(ApplySentMessageAction::class)->execute($message->conversation()->firstOrFail(), $message),
        ));

        $this->settleAsCountingAsSent($followUp->lead()->first(), $message, $message->sent_at);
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
