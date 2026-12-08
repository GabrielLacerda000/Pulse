<?php

namespace App\Actions;

use App\Data\AgentOutcomeData;
use App\Enums\AgentOutcome;
use App\Enums\MessageAuthor;
use App\Enums\ResponseMode;
use App\Models\Conversation;

/**
 * The one place that acts on what the Agent decided. Must run as the
 * Conversation's owner.
 */
final class HandleAgentOutcomeAction
{
    /** For the Lead, when the Agent hands over without saying so itself. */
    private const string HANDOVER_MESSAGE = 'Vou chamar uma pessoa para continuar o seu atendimento.';

    public function __construct(
        private readonly SendConversationMessageAction $sendMessage,
        private readonly RequestAttentionAction $requestAttention,
    ) {}

    public function execute(Conversation $conversation, AgentOutcomeData $outcome, ResponseMode $mode): void
    {
        match ($outcome->outcome) {
            AgentOutcome::REPLY => $this->reply($conversation, (string) $outcome->reply, $mode),
            AgentOutcome::NEEDS_ATTENTION => $this->handOver($conversation, $outcome, $mode),
            // Not acted on yet: nothing is sent.
            AgentOutcome::AUTOMATED_GREETING,
            AgentOutcome::OPT_OUT_REQUEST => null,
        };
    }

    private function handOver(Conversation $conversation, AgentOutcomeData $outcome, ResponseMode $mode): void
    {
        // First, so the User is told even if the send breaks.
        $this->requestAttention->execute($conversation, $outcome->reason ?? 'O Agente pediu a sua ajuda.');

        $this->reply($conversation, $outcome->reply ?? self::HANDOVER_MESSAGE, $mode);
    }

    private function reply(Conversation $conversation, string $reply, ResponseMode $mode): void
    {
        match ($mode) {
            ResponseMode::AUTOMATIC => $this->sendMessage->execute($conversation, $reply, MessageAuthor::AGENT),
            // Nothing goes to the Lead without the User's approval.
            ResponseMode::SUGGESTION => $conversation->suggest($reply),
            ResponseMode::MANUAL => null,
        };
    }
}
