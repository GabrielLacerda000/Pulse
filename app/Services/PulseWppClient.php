<?php

namespace App\Services;

use App\Concerns\LogsStructuredEvents;
use App\Data\PulseWppHealthData;
use App\Data\SendMessageResultData;
use App\Data\WhatsAppQrData;
use App\Data\WhatsAppStatusData;
use App\Enums\PulseWppErrorCode;
use App\Enums\WhatsAppConnectionStatus;
use App\Exceptions\PulseWppException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Throwable;

final class PulseWppClient
{
    use LogsStructuredEvents;

    public const string NOT_OWNER_MESSAGE = 'A conexão do WhatsApp pertence a outro usuário. Só ele pode enviar mensagens.';

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    /**
     * Unauthenticated infrastructure health check. Not indicative of whether
     * WhatsApp itself is connected — use status() for that.
     */
    public function health(): PulseWppHealthData
    {
        return PulseWppHealthData::from(
            $this->response($this->send(fn (): Response => Http::baseUrl($this->baseUrl)->acceptJson()->get('/health')))->json()
        );
    }

    public function status(): WhatsAppStatusData
    {
        return WhatsAppStatusData::from($this->get('/whatsapp/status')->json());
    }

    /**
     * An unreachable gateway counts as not connected.
     */
    public function isConnected(): bool
    {
        try {
            return $this->status()->status === WhatsAppConnectionStatus::CONNECTED;
        } catch (PulseWppException) {
            return false;
        }
    }

    /**
     * Like isConnected(), but a monitoring probe: it emits no whatsapp.api.request_* event,
     * so health checks stay out of the WhatsApp call log.
     */
    public function probeConnected(): bool
    {
        try {
            $response = $this->response($this->send(fn (): Response => $this->request()->get('/whatsapp/status')));

            return WhatsAppStatusData::from($response->json())->status === WhatsAppConnectionStatus::CONNECTED;
        } catch (PulseWppException) {
            return false;
        }
    }

    public function qr(): WhatsAppQrData
    {
        return WhatsAppQrData::from($this->get('/whatsapp/qr')->json());
    }

    public function connect(): WhatsAppStatusData
    {
        return WhatsAppStatusData::from($this->post('/whatsapp/connect')->json());
    }

    public function disconnect(): WhatsAppStatusData
    {
        return WhatsAppStatusData::from($this->post('/whatsapp/disconnect')->json());
    }

    /**
     * The single gateway connection belongs to the configured User. With none
     * configured it is anyone's on a developer's machine and no one's elsewhere,
     * since registration is open.
     */
    public function ownsConnection(int $userId): bool
    {
        $ownerId = config('services.pulse_wpp.owner_id');

        if (blank($ownerId)) {
            return app()->environment(['local', 'testing']);
        }

        return (int) $ownerId === $userId;
    }

    /**
     * Must run as the User sending.
     *
     * @param  string|null  $messageId  The WhatsApp id the message is to get, so
     *                                  its report can be matched (ADR 0011).
     *
     * @throws PulseWppException
     */
    public function sendMessage(string $phone, string $message, ?string $messageId = null): SendMessageResultData
    {
        if (! $this->ownsConnection((int) Auth::id())) {
            throw new PulseWppException(PulseWppErrorCode::NOT_GATEWAY_OWNER, self::NOT_OWNER_MESSAGE);
        }

        $response = $this->post('/messages', [
            'phone' => $phone,
            'message' => $message,
            ...($messageId === null ? [] : ['messageId' => $messageId]),
        ]);

        try {
            return SendMessageResultData::from($response->json());
        } catch (Throwable) {
            // The gateway accepted the request, so the message may have gone out.
            throw new PulseWppException(PulseWppErrorCode::INTERNAL_ERROR, 'Resposta inesperada do servidor do WhatsApp.', isOutcomeUnknown: true);
        }
    }

    private function get(string $endpoint): Response
    {
        return $this->authenticated($endpoint, fn (): Response => $this->request()->get($endpoint));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function post(string $endpoint, array $data = []): Response
    {
        return $this->authenticated($endpoint, fn (): Response => $this->request()->post($endpoint, $data));
    }

    /**
     * Runs an authenticated request, logging whatsapp.api.request_completed
     * on success, or whatsapp.api.request_failed before rethrowing on a
     * PulseWppException. health() intentionally
     * bypasses this (and the logging) since it isn't a WhatsApp API call.
     */
    private function authenticated(string $endpoint, callable $request): Response
    {
        $startedAt = hrtime(true);

        try {
            $response = $this->response($this->send($request));

            $this->logEvent('whatsapp.api.request_completed', [
                'endpoint' => $endpoint,
                'status' => $response->status(),
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            ]);

            return $response;
        } catch (PulseWppException $exception) {
            $this->logEvent('whatsapp.api.request_failed', [
                'endpoint' => $endpoint,
                'error_code' => $exception->errorCode->value,
                'error' => ['message' => $exception->getMessage()],
            ], 'warning');

            throw $exception;
        }
    }

    /**
     * Runs an HTTP call, converting a connection failure (pulse-wpp
     * offline/unreachable, no HTTP response received) into the same
     * exception type thrown for an error response.
     */
    private function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException $exception) {
            throw PulseWppException::unreachable($exception);
        }
    }

    private function response(Response $response): Response
    {
        if ($response->failed()) {
            throw PulseWppException::fromResponse($response);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)->withToken($this->apiKey)->acceptJson();
    }
}
