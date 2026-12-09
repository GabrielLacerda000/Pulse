<?php

namespace App\Http\Middleware;

use App\Concerns\LogsStructuredEvents;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * pulse-wpp signs the raw request body with a shared secret. Without one
 * configured on this side, nothing can be trusted.
 */
class VerifyPulseWppSignature
{
    use LogsStructuredEvents;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.pulse_wpp.webhook_secret');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        if ($secret === '' || ! hash_equals($expected, (string) $request->header('X-Pulse-Signature'))) {
            $this->logEvent('whatsapp.webhook.signature_rejected', [
                'secret_configured' => $secret !== '',
            ], 'warning');

            abort(401);
        }

        return $next($request);
    }
}
