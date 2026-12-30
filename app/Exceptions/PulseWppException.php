<?php

namespace App\Exceptions;

use App\Enums\PulseWppErrorCode;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use RuntimeException;

class PulseWppException extends RuntimeException
{
    /** cURL errors after which nothing can have reached the gateway: DNS and refused. */
    private const string NEVER_CONNECTED = '/cURL error (5|6|7):/';

    /**
     * @param  bool  $isOutcomeUnknown  Whether a send that raised this may still
     *                                  have gone out (ADR 0011).
     */
    public function __construct(
        public readonly PulseWppErrorCode $errorCode,
        string $message,
        public readonly bool $isOutcomeUnknown = false,
    ) {
        parent::__construct($message);
    }

    /**
     * A 4xx is a rejection. A 5xx leaves the outcome unknown, unless the
     * gateway names an error that says the message did not go out.
     */
    public static function fromResponse(Response $response): self
    {
        $code = PulseWppErrorCode::tryFrom((string) $response->json('error.code'));

        $isOutcomeUnknown = $response->serverError() && in_array($code, [
            null,
            PulseWppErrorCode::MESSAGE_SEND_UNCONFIRMED,
            PulseWppErrorCode::INTERNAL_ERROR,
        ], true);

        return new self(
            $code ?? PulseWppErrorCode::INTERNAL_ERROR,
            (string) ($response->json('error.message') ?? 'pulse-wpp request failed.'),
            $isOutcomeUnknown,
        );
    }

    /**
     * No response was received. A timeout or a dropped connection may come
     * after the request was delivered.
     */
    public static function unreachable(ConnectionException $exception): self
    {
        $message = $exception->getMessage();
        $neverConnected = preg_match(self::NEVER_CONNECTED, $message) === 1 && ! str_contains($message, 'timed out');

        return new self(
            PulseWppErrorCode::PROVIDER_UNREACHABLE,
            'Não foi possível se conectar ao servidor do WhatsApp.',
            ! $neverConnected,
        );
    }
}
