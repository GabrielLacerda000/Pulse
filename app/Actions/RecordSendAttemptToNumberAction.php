<?php

namespace App\Actions;

use App\Concerns\RetriesOnDatabaseLock;
use App\Enums\MessageAuthor;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Message;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Records the attempt of a Campaign recipient or Follow-up in the Conversation
 * with its number, opening one if needed, and links the two. All or nothing: the
 * link exists exactly when the gateway may be called (ADR 0011). Must run as the
 * owner.
 */
final class RecordSendAttemptToNumberAction
{
    use RetriesOnDatabaseLock;

    public function __construct(
        private readonly FindOrCreateConversationAction $findOrCreateConversation,
        private readonly RecordSendAttemptAction $recordAttempt,
    ) {}

    /**
     * @return array{Conversation, Message}
     *
     * @throws PDOException Nothing may be sent then. Its message carries the
     *                      content, so it must not be logged (ADR 0005).
     */
    public function execute(CampaignRecipient|FollowUp $attemptOf, string $content, MessageAuthor $author, ?Lead $lead): array
    {
        return $this->retryOnDatabaseLock(fn (): array => DB::transaction(function () use ($attemptOf, $content, $author, $lead): array {
            $conversation = $this->findOrCreateConversation->execute($attemptOf->phone);
            $message = $this->recordAttempt->execute($conversation, $content, $author, $lead);

            $attemptOf->newQuery()->whereKey($attemptOf->id)->update(['message_id' => $message->id]);

            return [$conversation, $message];
        }));
    }
}
