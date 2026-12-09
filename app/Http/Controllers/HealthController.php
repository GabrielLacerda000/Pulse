<?php

namespace App\Http\Controllers;

use App\Services\HealthCheck;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Exposes the ops:health checks as JSON to an external monitor, guarded by a bearer token.
 */
class HealthController extends Controller
{
    public function __invoke(Request $request, HealthCheck $healthCheck): JsonResponse
    {
        $expectedToken = (string) config('health.token');

        abort_if($expectedToken === '', 404);

        if (! hash_equals($expectedToken, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $report = $healthCheck->run();

        return response()->json($report->toArray(), $report->healthy() ? 200 : 503);
    }
}
