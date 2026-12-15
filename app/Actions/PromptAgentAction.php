<?php

namespace App\Actions;

use App\Ai\Agents\ConversationAgent;
use App\Data\AgentOutcomeData;
use App\Enums\AgentCallPurpose;
use App\Enums\AgentOutcome;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Exceptions\AgentProviderException;
use App\Models\AgentSetting;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\AgentProvider;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Messages\Message as AiMessage;
use Laravel\Ai\Responses\StructuredAgentResponse;

/**
 * Asks the User's Agent what to do about the messages awaiting an answer, with
 * Pulse's own history as context. Must run as the Conversation's owner.
 */
final class PromptAgentAction
{
    private const int HISTORY_LIMIT = 40;

    public function __construct(
        private readonly AgentProvider $agentProvider,
        private readonly LoadCompanyKnowledgeAction $loadCompanyKnowledge,
    ) {}

    /**
     * @param  Collection<int, Message>  $pending  Inbound messages, oldest first.
     *
     * @throws AgentProviderException
     */
    public function execute(Conversation $conversation, AgentSetting $setting, Collection $pending, AgentCallPurpose $purpose = AgentCallPurpose::REPLY): AgentOutcomeData
    {
        $agent = new ConversationAgent(
            $setting,
            $this->loadCompanyKnowledge->execute($conversation->user()->firstOrFail()),
            $this->history($conversation, $pending),
        );

        $prompt = $pending->map(fn (Message $message): string => $this->textOf($message))->implode("\n");

        $response = $this->agentProvider->run(
            $setting,
            fn (string $provider, string $model) => $agent->prompt($prompt, provider: $provider, model: $model),
            $purpose,
        );

        return $this->outcomeFrom($response instanceof StructuredAgentResponse ? $response->structured : []);
    }

    /**
     * What was said before, as far as it reached the other side.
     *
     * @param  Collection<int, Message>  $pending
     * @return array<int, AiMessage>
     */
    private function history(Conversation $conversation, Collection $pending): array
    {
        return $conversation->messages()
            ->where('status', MessageStatus::SENT)
            ->whereKeyNot($pending->modelKeys())
            ->latest('sent_at')
            ->latest('id')
            ->limit(self::HISTORY_LIMIT)
            ->get()
            ->reverse()
            ->map(fn (Message $message): AiMessage => new AiMessage(
                $message->direction === MessageDirection::INBOUND ? 'user' : 'assistant',
                $this->textOf($message),
            ))
            ->values()
            ->all();
    }

    private function textOf(Message $message): string
    {
        $label = $message->media_label === null ? null : "[{$message->media_label}]";

        return implode(' ', array_filter([$label, $message->content]));
    }

    /**
     * @param  array<array-key, mixed>  $structured
     *
     * @throws AgentProviderException
     */
    private function outcomeFrom(array $structured): AgentOutcomeData
    {
        $outcome = AgentOutcome::tryFrom((string) ($structured['outcome'] ?? ''));
        $reply = trim((string) ($structured['reply'] ?? ''));
        $reason = trim((string) ($structured['reason'] ?? ''));

        if ($outcome === null || ($outcome === AgentOutcome::REPLY && $reply === '')) {
            throw AgentProviderException::unusableAnswer();
        }

        return new AgentOutcomeData($outcome, $reply ?: null, $reason ?: null);
    }
}
