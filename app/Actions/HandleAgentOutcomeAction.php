<?php

namespace App\Actions;

use App\Concerns\RetriesOnDatabaseLock;
use App\Data\AgentOutcomeData;
use App\Enums\AgentOutcome;
use App\Enums\AttentionTrigger;
use App\Enums\MessageAuthor;
use App\Enums\MessageStatus;
use App\Enums\OptOutSource;
use App\Enums\ResponseMode;
use App\Jobs\RaiseUnconfirmedReplyAttentionJob;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\OptOut;
use Illuminate\Database\Eloquent\Collection;

/**
 * The one place that acts on what the Agent decided. Must run as the
 * Conversation's owner.
 */
final class HandleAgentOutcomeAction
{
    use RetriesOnDatabaseLock;

    /** For the Lead, when the Agent hands over without saying so itself. */
    private const string HANDOVER_MESSAGE = 'Vou chamar uma pessoa para continuar o seu atendimento.';

    private const string OPT_OUT_CONFIRMATION = 'Tudo bem, não vamos mais enviar mensagens para este número.';

    public function __construct(
        private readonly SendConversationMessageAction $sendMessage,
        private readonly RequestAttentionAction $requestAttention,
        private readonly MarkAsAutomatedGreetingAction $markAsAutomatedGreeting,
        private readonly RecordOptOutAction $recordOptOut,
    ) {}

    /**
     * An opted-out number gets nothing but the one confirmation of its request:
     * where the Agent would answer, it asks for the User instead.
     *
     * A detection may arrive in a Conversation the Agent is not answering, see
     * {@see AgentOutcome::isDetection()}.
     *
     * @param  ResponseMode  $mode  Manual wherever nothing may go to the Lead.
     * @param  Collection<int, Message>  $pending  What the outcome is about.
     */
    public function execute(Conversation $conversation, AgentOutcomeData $outcome, ResponseMode $mode, Collection $pending): void
    {
        match ($outcome->outcome) {
            AgentOutcome::REPLY => $this->reply($conversation, (string) $outcome->reply, $mode),
            AgentOutcome::NEEDS_ATTENTION => $this->handOver($conversation, $outcome, $mode),
            // The Agent stays silent.
            AgentOutcome::AUTOMATED_GREETING => $this->markAsAutomatedGreeting->execute($conversation, $pending),
            AgentOutcome::OPT_OUT_REQUEST => $this->optOut($conversation, $outcome, $mode),
        };
    }

    /**
     * Recorded whatever the mode; the Lead gets at most one confirmation.
     */
    private function optOut(Conversation $conversation, AgentOutcomeData $outcome, ResponseMode $mode): void
    {
        $optOut = $this->recordOptOut->execute($conversation->phone, OptOutSource::AGENT);

        if ($optOut->confirmed_at !== null) {
            return;
        }

        $confirmation = $outcome->reply ?? self::OPT_OUT_CONFIRMATION;

        match ($mode) {
            ResponseMode::AUTOMATIC => $this->confirmOptOut($conversation, $optOut, $confirmation),
            ResponseMode::SUGGESTION => $this->retryOnDatabaseLock(fn () => $conversation->suggest($confirmation, isOptOutConfirmation: true)),
            ResponseMode::MANUAL => null,
        };
    }

    private function confirmOptOut(Conversation $conversation, OptOut $optOut, string $confirmation): void
    {
        // Claimed before sending, so it is sent once.
        $claimed = OptOut::query()
            ->whereKey($optOut->id)
            ->whereNull('confirmed_at')
            ->update(['confirmed_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $message = $this->send($conversation, $confirmation);

        if ($message->status === MessageStatus::FAILED) {
            OptOut::query()->whereKey($optOut->id)->update(['confirmed_at' => null]);
        }
    }

    private function handOver(Conversation $conversation, AgentOutcomeData $outcome, ResponseMode $mode): void
    {
        // First, so the User is told even if the send breaks.
        $this->requestAttention->execute($conversation, $outcome->reason ?? 'O Agente pediu a sua ajuda.');

        // The request just raised already says why.
        if (! $this->isOptedOut($conversation)) {
            $this->reply($conversation, $outcome->reply ?? self::HANDOVER_MESSAGE, $mode);
        }
    }

    private function reply(Conversation $conversation, string $reply, ResponseMode $mode): void
    {
        if ($mode !== ResponseMode::MANUAL && $this->isOptedOut($conversation)) {
            $trigger = AttentionTrigger::OPTED_OUT;
            $this->requestAttention->execute($conversation, $trigger->reason(), $trigger);

            return;
        }

        match ($mode) {
            ResponseMode::AUTOMATIC => $this->send($conversation, $reply),
            // Nothing goes to the Lead without the User's approval.
            ResponseMode::SUGGESTION => $this->retryOnDatabaseLock(fn () => $conversation->suggest($reply)),
            ResponseMode::MANUAL => null,
        };
    }

    private function isOptedOut(Conversation $conversation): bool
    {
        return OptOut::covers($conversation->user_id, $conversation->phone);
    }

    /**
     * The User is told of a message the Lead did not get, and of one they may
     * not have got, since both would otherwise go unnoticed.
     */
    private function send(Conversation $conversation, string $content): Message
    {
        $message = $this->sendMessage->execute($conversation, $content, MessageAuthor::AGENT);

        // Asked for later, and only if no report has confirmed it by then.
        if ($message->status === MessageStatus::UNCONFIRMED && $message->exists) {
            RaiseUnconfirmedReplyAttentionJob::dispatch($conversation->id, $message->id)
                ->delay(now()->addMinutes(RaiseUnconfirmedReplyAttentionJob::DELAY_MINUTES));
        }

        // A request already open, as in a hand-over, keeps its own reason.
        if ($message->status === MessageStatus::FAILED && ! $conversation->attentionRequest()->exists()) {
            $trigger = AttentionTrigger::SEND_FAILED;
            $this->requestAttention->execute($conversation, $trigger->reason(), $trigger);
        }

        return $message;
    }
}
