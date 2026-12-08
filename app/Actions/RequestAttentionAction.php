<?php

namespace App\Actions;

use App\Concerns\LogsStructuredEvents;
use App\Concerns\RetriesOnDatabaseLock;
use App\Enums\AttentionTrigger;
use App\Models\Conversation;

/**
 * Raises an Attention request. Must run as the Conversation's owner.
 */
final class RequestAttentionAction
{
    use LogsStructuredEvents, RetriesOnDatabaseLock;

    /**
     * @param  AttentionTrigger|null  $trigger  Null when the Agent asked.
     */
    public function execute(Conversation $conversation, string $reason, ?AttentionTrigger $trigger = null): void
    {
        $this->retryOnDatabaseLock(fn () => $conversation->requestAttention($reason));

        // Pulse sends nothing here, and an earlier draft no longer fits. When
        // the Agent asked, its own handover draft replaces that one instead.
        if ($trigger !== null) {
            $this->retryOnDatabaseLock(fn () => $conversation->suggestion()->delete());
        }

        // The Agent's reason may quote the Lead, so it is not logged.
        $this->logEvent('agent.attention.requested', [
            'user_id' => $conversation->user_id,
            'conversation_id' => $conversation->id,
            'trigger' => $trigger === null ? 'agent' : $trigger->value,
        ]);
    }
}
