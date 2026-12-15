<?php

namespace App\Exceptions;

use Aws\Exception\AwsException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use RuntimeException;
use Throwable;

/**
 * Why the Agent's provider could not be used. The message is shown to the User.
 *
 * Provider errors may quote the API key, so neither their message nor the
 * original exception is ever carried over.
 */
class AgentProviderException extends RuntimeException
{
    private function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly bool $isTransient = false,
    ) {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('Salve o provedor, o modelo e a chave antes de testar.');
    }

    public static function addressNotAllowed(): self
    {
        return new self('O endereço do provedor não é permitido. Use uma URL https pública.');
    }

    public static function unusableAnswer(): self
    {
        return new self('O provedor não respondeu no formato esperado.');
    }

    public static function fromThrowable(Throwable $exception): self
    {
        $status = self::statusOf($exception);

        $message = match (true) {
            $exception instanceof RateLimitedException => 'O provedor limitou as requisições. Tente novamente em instantes.',
            $exception instanceof InsufficientCreditsException => 'A conta no provedor está sem créditos.',
            $exception instanceof ProviderOverloadedException => 'O provedor está indisponível. Tente novamente em instantes.',
            $exception instanceof ProviderConnectionException, $exception instanceof ConnectionException => 'Não foi possível conectar ao provedor.',
            $status === 401, $status === 403 => 'O provedor recusou a chave de API.',
            $status === 404 => 'Modelo ou endereço não encontrado no provedor.',
            $status === 400, $status === 422 => 'O provedor recusou a requisição. Confira o modelo e a chave.',
            default => 'O provedor não respondeu como esperado. Confira os dados salvos.',
        };

        return new self($message, $status, self::isTransientFailure($exception, $status));
    }

    /**
     * Whether trying again later may work: a rate limit, an overloaded
     * provider or a connection failure. A refused key, a missing model or an
     * answer in the wrong format will not fix itself.
     */
    private static function isTransientFailure(Throwable $exception, ?int $status): bool
    {
        return $exception instanceof RateLimitedException
            || $exception instanceof ProviderOverloadedException
            || $exception instanceof ProviderConnectionException
            || $exception instanceof ConnectionException
            || in_array($status, [408, 429, 500, 502, 503, 504, 529], true);
    }

    private static function statusOf(?Throwable $exception): ?int
    {
        for (; $exception !== null; $exception = $exception->getPrevious()) {
            if ($exception instanceof RequestException) {
                return $exception->response->status();
            }

            if ($exception instanceof AwsException) {
                return $exception->getStatusCode();
            }
        }

        return null;
    }
}
