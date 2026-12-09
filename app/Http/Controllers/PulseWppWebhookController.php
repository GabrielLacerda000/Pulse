<?php

namespace App\Http\Controllers;

use App\Actions\ReceivePulseWppMessageAction;
use App\Concerns\LogsStructuredEvents;
use App\Concerns\RunsAsOwner;
use App\Data\PulseWppMessageData;
use App\Enums\MessageDirection;
use App\Enums\MessageOrigin;
use App\Enums\MessageType;
use App\Http\Requests\PulseWppWebhookRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use PDOException;

/**
 * Receives pulse-wpp's message reports. There is no authenticated user here:
 * the single gateway connection belongs to the configured one.
 */
class PulseWppWebhookController extends Controller
{
    use LogsStructuredEvents, RunsAsOwner;

    public function __invoke(PulseWppWebhookRequest $request, ReceivePulseWppMessageAction $action): Response
    {
        $ownerId = (int) config('services.pulse_wpp.owner_id');

        // A 503 keeps the message in the gateway's outbox until this is fixed.
        if (! User::query()->whereKey($ownerId)->exists()) {
            $this->logEvent('whatsapp.webhook.owner_missing', ['user_id' => $ownerId], 'error');

            return response()->noContent(503);
        }

        $data = $this->messageData($request);

        try {
            $this->runAsOwner($ownerId, fn () => $action->execute($data));
        } catch (PDOException $exception) {
            // Not rethrown: a database error's message carries the bound
            // values, and message content is never logged (ADR 0005).
            $this->logEvent('whatsapp.webhook.write_failed', [
                'user_id' => $ownerId,
                'event_id' => $data->eventId,
                'sql_state' => $exception->getCode(),
            ], 'error');

            return response()->noContent(503);
        }

        return response()->noContent();
    }

    private function messageData(PulseWppWebhookRequest $request): PulseWppMessageData
    {
        $payload = $request->validated();

        return new PulseWppMessageData(
            eventId: $payload['eventId'],
            messageId: $payload['messageId'],
            phone: $payload['phone'],
            direction: MessageDirection::from($payload['direction']),
            origin: MessageOrigin::tryFrom($payload['origin']),
            type: MessageType::tryFrom($payload['type']) ?? MessageType::OTHER,
            text: $payload['text'] ?? null,
            timestamp: CarbonImmutable::parse($payload['timestamp'])->utc(),
        );
    }
}
