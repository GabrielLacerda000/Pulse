<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Enums\CampaignRecipientSkipReason;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\RunningSend;
use App\Exceptions\CampaignStartBlockedException;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Services\PulseWppClient;
use App\Services\SendGuard;

final class StartCampaignAction
{
    use LogsStructuredEvents;

    public function __construct(
        private readonly PulseWppClient $client,
        private readonly SendGuard $guard,
    ) {}

    /**
     * Start a draft Campaign's send: guard against a concurrent run (another
     * Campaign or a Follow-up batch) and a disconnected WhatsApp session, then
     * dispatch the sequential sender.
     *
     * The concurrency guard and the running-flag update happen inside the
     * SendGuard lock, so two start requests fired at the same time can't both
     * pass the guard before either marks itself running.
     *
     * Only the first recipient's job is dispatched here: each job claims
     * and sends to exactly one recipient, then dispatches the next one
     * itself (see SendCampaignRecipientJob).
     *
     * @throws CampaignStartBlockedException
     */
    public function execute(Campaign $campaign): void
    {
        $this->guard->exclusively($campaign->user_id, function () use ($campaign): void {
            if (! $this->client->ownsConnection($campaign->user_id)) {
                $this->logEvent('campaign.start_blocked', [
                    ...$this->campaignLogContext($campaign),
                    'reason' => 'not_gateway_owner',
                ], 'notice');

                throw new CampaignStartBlockedException(__(PulseWppClient::NOT_OWNER_MESSAGE));
            }

            $running = $this->guard->running($campaign->user_id);

            if ($running !== null) {
                $this->logEvent('campaign.start_blocked', [
                    ...$this->campaignLogContext($campaign),
                    'reason' => $running === RunningSend::CAMPAIGN ? 'concurrent_run' : 'follow_up_batch_running',
                ], 'notice');

                throw new CampaignStartBlockedException($running->blockedMessage());
            }

            if (! $this->client->isConnected()) {
                $this->logEvent('campaign.start_blocked', [
                    ...$this->campaignLogContext($campaign),
                    'reason' => 'whatsapp_disconnected',
                ], 'notice');

                throw new CampaignStartBlockedException(
                    __('Conecte o WhatsApp antes de iniciar a campanha.')
                );
            }

            $campaign->update(['status' => CampaignStatus::RUNNING, 'started_at' => now()]);

            $this->logEvent('campaign.started', $this->campaignLogContext($campaign));
        });

        $this->skipBeforeRun($campaign);

        $firstRecipient = $campaign->recipients()
            ->where('status', CampaignRecipientStatus::PENDING)
            ->orderBy('id')
            ->first();

        if ($firstRecipient === null) {
            $campaign->update(['status' => CampaignStatus::COMPLETED, 'completed_at' => now()]);

            return;
        }

        SendCampaignRecipientJob::dispatch($firstRecipient);
    }

    /**
     * Left out before the run, so no delay is spent on them: numbers that opted
     * out or that their Lead has left, and every recipient but the first of a repeated number. The job
     * checks Opt-outs again, for numbers that opt out while it runs.
     */
    private function skipBeforeRun(Campaign $campaign): void
    {
        $variants = new BrazilianPhoneVariantsAction;
        $taken = [];

        $recipients = $campaign->recipients()
            ->with('lead')
            ->where('status', CampaignRecipientStatus::PENDING)
            ->orderBy('id')
            ->get();

        foreach ($recipients as $recipient) {
            if ($recipient->isOptedOut($campaign->user_id)) {
                $this->skip($campaign, $recipient, CampaignRecipientSkipReason::OPT_OUT);

                continue;
            }

            if ($recipient->isForAbandonedPhone()) {
                $this->skip($campaign, $recipient, CampaignRecipientSkipReason::PHONE_CHANGED);

                continue;
            }

            // Every way of writing the number gives the same list.
            $number = $variants->execute($recipient->phone)[0];

            if (isset($taken[$number])) {
                $this->skip($campaign, $recipient, CampaignRecipientSkipReason::REPEATED_NUMBER);

                continue;
            }

            $taken[$number] = true;
        }
    }

    private function skip(Campaign $campaign, CampaignRecipient $recipient, CampaignRecipientSkipReason $reason): void
    {
        $recipient->update(['status' => CampaignRecipientStatus::SKIPPED, 'skip_reason' => $reason]);

        $this->logEvent('campaign.recipient.skipped', [
            ...$this->campaignLogContext($campaign),
            'campaign_recipient_id' => $recipient->id,
            'reason' => $reason->value,
        ]);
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
}
