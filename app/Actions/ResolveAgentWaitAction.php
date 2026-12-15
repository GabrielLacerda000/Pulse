<?php

namespace App\Actions;

use App\Data\AgentWaitData;
use App\Enums\MessageDirection;
use App\Enums\ResponseMode;
use App\Jobs\ReplyAsAgentJob;
use App\Models\AgentSetting;
use App\Models\Conversation;
use App\Services\PulseWppClient;
use Carbon\CarbonImmutable;

/**
 * Whether the Agent is about to answer a Conversation, and when. Mirrors the
 * conditions of ReplyAsAgentJob: only the latest message of a Lead counts, and
 * every new one restarts the wait.
 */
final class ResolveAgentWaitAction
{
    /**
     * How long past the due time the Agent still counts as writing: the
     * ReplyAsAgentJob timeout. Retries after a temporary provider failure
     * extend it, see {@see ReplyAsAgentJob::retryBudgetSeconds()}. Beyond it,
     * nothing is coming.
     */
    public const int WRITING_GRACE_SECONDS = 120;

    public function __construct(private readonly PulseWppClient $client) {}

    public function execute(Conversation $conversation, AgentSetting $setting): ?AgentWaitData
    {
        if (! $this->mayAnswer($conversation, $setting)) {
            return null;
        }

        $latest = $conversation->messages()->latest('id')->first();

        if ($latest === null || $latest->direction !== MessageDirection::INBOUND || $latest->is_automated_greeting) {
            return null;
        }

        $startedAt = CarbonImmutable::instance($latest->created_at);
        $dueAt = $startedAt->addSeconds($setting->reply_delay_seconds);
        $now = CarbonImmutable::now();

        if ($now->greaterThan($dueAt->addSeconds(self::WRITING_GRACE_SECONDS + ReplyAsAgentJob::retryBudgetSeconds()))) {
            return null;
        }

        return new AgentWaitData($startedAt, $dueAt, $now);
    }

    private function mayAnswer(Conversation $conversation, AgentSetting $setting): bool
    {
        return $conversation->lead_id !== null
            && $setting->isConfigured()
            && $this->client->ownsConnection($conversation->user_id)
            && $conversation->effectiveResponseMode($setting->default_response_mode) !== ResponseMode::MANUAL
            && ! $conversation->attentionRequest()->exists()
            && ! $conversation->suggestion()->exists();
    }
}
