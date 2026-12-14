<?php

namespace App\Http\Middleware;

use App\Services\PulseWppClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Whoever reaches the connection screen can pair a phone or disconnect the
 * gateway, so only its owner does.
 */
class EnsureWhatsAppConnectionOwner
{
    public function __construct(private readonly PulseWppClient $client) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->client->ownsConnection((int) $request->user()?->id), 403);

        return $next($request);
    }
}
