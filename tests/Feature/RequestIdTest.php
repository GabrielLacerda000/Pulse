<?php

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Formatter\JsonFormatter;

class RequestIdProbeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function handle(): void
    {
        Log::channel('request_id_probe')->info('probe.job');
    }
}

/**
 * Points a throwaway JSON log channel at a file and returns its path.
 */
function requestIdProbeLog(): string
{
    $path = storage_path('logs/request-id-probe.log');
    @unlink($path);

    config(['logging.channels.request_id_probe' => [
        'driver' => 'single',
        'path' => $path,
        'formatter' => JsonFormatter::class,
    ]]);

    return $path;
}

/**
 * @return array<int, array<string, mixed>>
 */
function requestIdProbeLines(string $path): array
{
    $lines = array_map(
        fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
        array_filter(explode("\n", (string) file_get_contents($path))),
    );
    @unlink($path);

    return array_values($lines);
}

/**
 * @param  array<string, mixed>  $line
 */
function requestIdOf(array $line): ?string
{
    return $line['extra']['request_id'] ?? null;
}

beforeEach(function () {
    Route::get('/_probe', function () {
        Log::channel('request_id_probe')->info('probe.request');
        RequestIdProbeJob::dispatch();

        return 'ok';
    })->middleware('web');

    Route::get('/_boom', fn () => throw new RuntimeException('boom'))->middleware('web');
});

test('every web response carries a generated X-Request-Id', function () {
    $first = $this->get('/_probe')->headers->get('X-Request-Id');
    $second = $this->get('/_probe')->headers->get('X-Request-Id');

    expect($first)->toBeString()->not->toBeEmpty()
        ->and($second)->not->toBe($first);
});

test('an X-Request-Id sent by the client is ignored', function () {
    $response = $this->withHeader('X-Request-Id', 'evil-INJECTED')->get('/_probe');

    expect($response->headers->get('X-Request-Id'))->not->toContain('INJECTED');
});

test('the request and the job it dispatched log the same request_id', function () {
    config(['queue.default' => 'database']);
    $path = requestIdProbeLog();

    $id = $this->get('/_probe')->headers->get('X-Request-Id');

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->value('payload'))->toContain($id);

    Context::flush();
    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    $lines = requestIdProbeLines($path);

    expect($lines)->toHaveCount(2)
        ->and(requestIdOf($lines[0]))->toBe($id)
        ->and(requestIdOf($lines[1]))->toBe($id);
});

test('the 500 error page shows the request id', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $response = $this->get('/_boom');
    $id = $response->headers->get('X-Request-Id');

    $response->assertStatus(500);
    $response->assertInertia(fn ($page) => $page
        ->component('Error')
        ->where('status', 500)
        ->where('requestId', $id));
});
