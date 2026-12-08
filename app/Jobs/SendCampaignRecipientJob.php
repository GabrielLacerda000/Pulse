<?php

namespace App\Jobs;

use App\Actions\FindOrCreateConversationAction;
use App\Actions\MarkLeadAsContactedAction;
use App\Actions\RecordOutboundMessageAction;
use App\Actions\RenderMessageTemplateAction;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RunsAsOwner;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\MessageAuthor;
use App\Enums\PulseWppErrorCode;
use App\Exceptions\PulseWppException;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Lead;
use App\Services\PulseWppClient;
use Closure;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Sends to exactly one campaign recipient, since there's only one WhatsApp
 * connection to work with. Before sending anything, it atomically claims
 * its recipient with a conditional `pending -> processing` update: if the
 * claim fails (the recipient was already claimed by another instance of
 * this job), the job stops immediately with no send and no further
 * dispatch. That's what makes it safe for two overlapping instances of the
 * same job to exist without racing to send to (and record) the same
 * recipient.
 *
 * On success, the recipient moves processing -> sent, the message is recorded
 * in the number's Conversation, and its Lead, if still `new`, moves to
 * `contacted`. On a non-auth failure, processing -> failed. A
 * WHATSAPP_AUTH_REQUIRED error aborts the whole run instead: it marks every still-pending (or currently claimed)
 * recipient failed with that error code and leaves the campaign FAILED,
 * without setting completed_at.
 *
 * If the job itself times out or throws unhandled (tries is 1, so this is
 * terminal), Laravel's failed() callback resolves the stuck recipient
 * (still processing) to failed with an INTERNAL_ERROR code and continues
 * the chain, rather than leaving it stranded and killing the whole run.
 * If it failed before claiming (recipient still pending) and the campaign is
 * still running, the same recipient is queued again, up to MAX_REQUEUES times.
 *
 * When there's more work to do, the job dispatches the next pending
 * recipient's job with a random delay instead of sleeping in-process, so no
 * single job instance ever runs long enough to be reclaimed by the queue
 * as "stuck".
 *
 * Once every recipient has a final outcome, the campaign's own status is
 * derived from the sent/failed counts (see Campaign::terminalStatusFor):
 * all sent is COMPLETED, all failed is FAILED, a mix is PARTIAL.
 *
 * Recording a recipient's outcome is retried on transient SQLite "database
 * is locked" errors (see docs/adr/0004-retry-sqlite-lock-errors-in-send-campaign-job.md):
 * the shared queue/app database can be busy at the exact moment we write.
 * If it still fails after retrying, the recipient is left as-is and the run
 * continues rather than aborting the whole campaign over one write.
 */
final class SendCampaignRecipientJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, LogsStructuredEvents, Queueable, RunsAsOwner, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    private const MAX_REQUEUES = 3;

    private const LOCK_RETRY_ATTEMPTS = 3;

    private const LOCK_RETRY_DELAY_MS = 200;

    /**
     * Not promoted: jobs already queued without this property must keep the
     * default when unserialized.
     */
    public int $requeueCount = 0;

    public function __construct(public readonly CampaignRecipient $recipient, int $requeueCount = 0)
    {
        $this->requeueCount = $requeueCount;
    }

    public function handle(PulseWppClient $client, RenderMessageTemplateAction $renderer): void
    {
        $this->runAsOwner($this->ownerId(), fn () => $this->send($client, $renderer));
    }

    /**
     * Read without the owner scope, since it is what decides who to run as.
     */
    private function ownerId(): int
    {
        return (int) $this->retryOnDatabaseLock(fn () => Campaign::withoutGlobalScopes()
            ->whereKey($this->recipient->campaign_id)
            ->value('user_id'));
    }

    private function send(PulseWppClient $client, RenderMessageTemplateAction $renderer): void
    {
        $claimed = CampaignRecipient::query()
            ->whereKey($this->recipient->id)
            ->where('status', CampaignRecipientStatus::PENDING)
            ->update(['status' => CampaignRecipientStatus::PROCESSING]);

        if ($claimed === 0) {
            $this->logEvent('campaign.recipient.claim_missed', $this->recipientLogContext());

            return;
        }

        $campaign = $this->recipient->campaign;
        $message = $campaign->messages->random();
        $lead = $this->recipient->lead ?? new Lead(['company_name' => $this->recipient->company_name]);
        $rendered = $renderer->renderContent($message->content, $lead);

        $whatsappMessageId = null;
        $errorCode = null;

        try {
            $whatsappMessageId = $client->sendMessage($this->recipient->phone, $rendered)->messageId;
        } catch (PulseWppException $exception) {
            if ($exception->errorCode === PulseWppErrorCode::WHATSAPP_AUTH_REQUIRED) {
                $this->abortForAuthRequired($campaign, $exception->errorCode);

                return;
            }

            $errorCode = $exception->errorCode;
        }

        $this->recordOutcome([
            'campaign_message_id' => $message->id,
            'rendered_content' => $rendered,
            'status' => $errorCode === null ? CampaignRecipientStatus::SENT : CampaignRecipientStatus::FAILED,
            'error_code' => $errorCode,
        ]);

        if ($errorCode === null) {
            $this->logEvent('campaign.recipient.sent', [
                ...$this->recipientLogContext(),
                'campaign_message_id' => $message->id,
            ]);

            $this->recordInConversation($rendered, $whatsappMessageId);
            $this->markLeadAsContacted();
        } else {
            $this->logEvent('campaign.recipient.failed', [
                ...$this->recipientLogContext(),
                'error_code' => $errorCode,
            ], 'warning');
        }

        $this->dispatchNextOrFinalize($campaign);
    }

    /**
     * All recipients still pending (or claimed by this job) are marked
     * failed with the auth error, and the campaign is left FAILED with no
     * completed_at, since the run was aborted rather than finished.
     */
    private function abortForAuthRequired(Campaign $campaign, PulseWppErrorCode $errorCode): void
    {
        $this->recordOutcome([
            'status' => CampaignRecipientStatus::FAILED,
            'error_code' => $errorCode,
        ]);

        $campaign->recipients()
            ->where('status', CampaignRecipientStatus::PENDING)
            ->update(['status' => CampaignRecipientStatus::FAILED, 'error_code' => $errorCode]);

        $campaign->update(['status' => CampaignStatus::FAILED]);

        $this->logEvent('campaign.aborted_auth_required', $this->campaignLogContext($campaign), 'warning');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordOutcome(array $attributes): void
    {
        try {
            $this->retryOnDatabaseLock(fn () => $this->recipient->update($attributes));
        } catch (Throwable $exception) {
            $this->logEvent('campaign.recipient.outcome_write_failed', [
                ...$this->recipientLogContext(),
                'exception' => $exception,
            ], 'error');
        }
    }

    /**
     * A failed write is logged and swallowed, as in markLeadAsContacted(). The
     * exception itself is not logged: it carries the message content.
     */
    private function recordInConversation(string $content, ?string $whatsappMessageId): void
    {
        try {
            $this->retryOnDatabaseLock(function () use ($content, $whatsappMessageId): void {
                app(RecordOutboundMessageAction::class)->execute(
                    app(FindOrCreateConversationAction::class)->execute($this->recipient->phone),
                    $content,
                    MessageAuthor::CAMPAIGN,
                    $whatsappMessageId,
                    $this->recipient->lead,
                );
            });
        } catch (Throwable $exception) {
            $this->logEvent('campaign.recipient.conversation_write_failed', [
                ...$this->recipientLogContext(),
                'exception_class' => $exception::class,
            ], 'error');
        }
    }

    /**
     * A failed write is logged and swallowed: the message already went out, and
     * the rest of the run must still be dispatched.
     */
    private function markLeadAsContacted(): void
    {
        try {
            $this->retryOnDatabaseLock(function (): void {
                $lead = $this->recipient->lead()->first();

                if ($lead !== null) {
                    app(MarkLeadAsContactedAction::class)->execute($lead);
                }
            });
        } catch (Throwable $exception) {
            $this->logEvent('campaign.recipient.lead_status_write_failed', [
                ...$this->recipientLogContext(),
                'exception' => $exception,
            ], 'error');
        }
    }

    private function dispatchNextOrFinalize(Campaign $campaign): void
    {
        $next = $campaign->recipients()
            ->where('status', CampaignRecipientStatus::PENDING)
            ->orderBy('id')
            ->first();

        if ($next === null) {
            $counts = $campaign->progressCounts();
            $status = Campaign::terminalStatusFor($counts['sent'], $counts['failed']);

            $campaign->update(['status' => $status, 'completed_at' => now()]);

            $this->logEvent(
                $status === CampaignStatus::FAILED ? 'campaign.failed' : 'campaign.completed',
                [...$this->campaignLogContext($campaign), 'final_status' => $status->value],
            );

            return;
        }

        self::dispatch($next)->delay($this->randomDelaySeconds($campaign));
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    private function retryOnDatabaseLock(Closure $callback): mixed
    {
        return retry(
            self::LOCK_RETRY_ATTEMPTS,
            $callback,
            self::LOCK_RETRY_DELAY_MS,
            fn (Throwable $exception) => $exception instanceof QueryException
                && str_contains($exception->getMessage(), 'database is locked'),
        );
    }

    public function failed(?Throwable $exception): void
    {
        $this->runAsOwner($this->ownerId(), fn () => $this->resolveFailure($exception));
    }

    private function resolveFailure(?Throwable $exception): void
    {
        $this->logEvent('campaign.job_failed', [
            ...$this->recipientLogContext(),
            'exception' => $exception,
        ], 'error');

        $updated = CampaignRecipient::query()
            ->whereKey($this->recipient->id)
            ->where('status', CampaignRecipientStatus::PROCESSING)
            ->update(['status' => CampaignRecipientStatus::FAILED, 'error_code' => PulseWppErrorCode::INTERNAL_ERROR]);

        if ($updated === 0) {
            $this->requeueIfNeverClaimed();

            return;
        }

        $this->dispatchNextOrFinalize($this->recipient->campaign);
    }

    private function requeueIfNeverClaimed(): void
    {
        $isStillPending = CampaignRecipient::query()
            ->whereKey($this->recipient->id)
            ->where('status', CampaignRecipientStatus::PENDING)
            ->exists();

        if (! $isStillPending) {
            return;
        }

        $campaign = $this->recipient->campaign->refresh();

        if ($campaign->status !== CampaignStatus::RUNNING) {
            return;
        }

        if ($this->requeueCount >= self::MAX_REQUEUES) {
            $this->logEvent('campaign.recipient.requeue_exhausted', [
                ...$this->recipientLogContext(),
                'requeue_count' => $this->requeueCount,
            ], 'error');

            return;
        }

        $requeueCount = $this->requeueCount + 1;

        try {
            // Block body on purpose: the PendingDispatch must be destructed
            // (and so written to the queue) inside the retried callback.
            $this->retryOnDatabaseLock(function () use ($campaign, $requeueCount): void {
                self::dispatch($this->recipient, $requeueCount)->delay($this->randomDelaySeconds($campaign));
            });
        } catch (Throwable $exception) {
            $this->logEvent('campaign.recipient.requeue_failed', [
                ...$this->recipientLogContext(),
                'exception' => $exception,
            ], 'error');

            return;
        }

        $this->logEvent('campaign.recipient.requeued', [
            ...$this->recipientLogContext(),
            'requeue_count' => $requeueCount,
        ], 'warning');
    }

    private function randomDelaySeconds(Campaign $campaign): int
    {
        return random_int($campaign->delay_min_seconds, $campaign->delay_max_seconds);
    }

    /**
     * @return array{campaign_id: int, user_id: int}
     */
    private function campaignLogContext(Campaign $campaign): array
    {
        return [
            'campaign_id' => $campaign->id,
            'user_id' => $campaign->user_id,
        ];
    }

    /**
     * @return array{campaign_id: int, user_id: int, campaign_recipient_id: int}
     */
    private function recipientLogContext(): array
    {
        return [
            ...$this->campaignLogContext($this->recipient->campaign),
            'campaign_recipient_id' => $this->recipient->id,
        ];
    }
}
