<?php

namespace App\Actions;

use App\Enums\MessageAuthor;
use App\Models\Conversation;
use App\Models\Message;

/**
 * What a message that counts as sent means for its Lead: it enters the Cadence
 * and, unless the Agent wrote it, a `new` Lead moves to `contacted`. The Agent
 * never moves Leads through the pipeline. Safe to apply again, as when a report
 * confirms an unconfirmed message. Must run as the Lead's owner.
 */
final class ApplySentMessageAction
{
    public function __construct(
        private readonly EnterCadenceAction $enterCadence,
        private readonly MarkLeadAsContactedAction $markLeadAsContacted,
    ) {}

    public function execute(Conversation $conversation, Message $message): void
    {
        $lead = $message->lead()->first();

        if ($lead === null) {
            return;
        }

        $this->enterCadence->execute($lead, $conversation, $message);

        if ($message->author !== MessageAuthor::AGENT) {
            $this->markLeadAsContacted->execute($lead);
        }
    }
}
