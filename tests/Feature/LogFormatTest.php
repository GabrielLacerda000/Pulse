<?php

use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;

/**
 * Loads config/logging.php as if the process had the given environment.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function loggingConfigWith(array $env): array
{
    $keys = ['LOG_FORMAT', 'LOG_STACK', 'APP_ENV'];
    $previous = [];

    foreach ($keys as $key) {
        $previous[$key] = getenv($key);
        putenv($key);
        unset($_ENV[$key], $_SERVER[$key]);
    }
    foreach ($env as $key => $value) {
        putenv("{$key}={$value}");
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    try {
        return require config_path('logging.php');
    } finally {
        foreach ($keys as $key) {
            unset($_ENV[$key], $_SERVER[$key]);
            if ($previous[$key] === false) {
                putenv($key);
            } else {
                putenv("{$key}={$previous[$key]}");
            }
        }
    }
}

test('LOG_FORMAT=json makes the events and exception channels use the JSON formatter', function () {
    $config = loggingConfigWith(['LOG_FORMAT' => 'json', 'APP_ENV' => 'local']);

    expect($config['channels']['events']['formatter'])->toBe(JsonFormatter::class)
        ->and($config['channels']['daily']['formatter'])->toBe(JsonFormatter::class)
        ->and($config['channels']['single']['formatter'])->toBe(JsonFormatter::class);
});

test('LOG_FORMAT=line keeps the readable default formatter', function () {
    $config = loggingConfigWith(['LOG_FORMAT' => 'line', 'APP_ENV' => 'production']);

    expect($config['channels']['events']['formatter'])->toBe('default')
        ->and($config['channels']['daily']['formatter'])->toBe('default');
});

test('format defaults to JSON in production and readable elsewhere', function () {
    expect(loggingConfigWith(['APP_ENV' => 'production'])['channels']['events']['formatter'])->toBe(JsonFormatter::class)
        ->and(loggingConfigWith(['APP_ENV' => 'local'])['channels']['events']['formatter'])->toBe('default');
});

test('the stack defaults to daily in production and single elsewhere', function () {
    expect(loggingConfigWith(['APP_ENV' => 'production'])['channels']['stack']['channels'])->toBe(['daily'])
        ->and(loggingConfigWith(['APP_ENV' => 'local'])['channels']['stack']['channels'])->toBe(['single'])
        ->and(loggingConfigWith(['APP_ENV' => 'production', 'LOG_STACK' => 'single,stderr'])['channels']['stack']['channels'])->toBe(['single', 'stderr']);
});

test('daily exception logs keep 14 days by default', function () {
    expect(loggingConfigWith(['APP_ENV' => 'production'])['channels']['daily']['max_files'])->toBe(14);
});

test('an events line is valid JSON with event name, level, date and context under the json format', function () {
    $path = storage_path('logs/events-format-test.log');
    @unlink($path);

    config([
        'logging.channels.events_json_test' => [
            ...loggingConfigWith(['LOG_FORMAT' => 'json'])['channels']['events'],
            'driver' => 'single',
            'path' => $path,
        ],
    ]);

    Log::channel('events_json_test')->info('campaign.started', ['campaign_id' => 7, 'user_id' => 3]);

    $line = json_decode(trim((string) file_get_contents($path)), true, flags: JSON_THROW_ON_ERROR);
    @unlink($path);

    expect($line['message'])->toBe('campaign.started')
        ->and($line['level_name'])->toBe('INFO')
        ->and($line['datetime'])->toBeString()
        ->and($line['context'])->toBe(['campaign_id' => 7, 'user_id' => 3]);
});

test('the readable format keeps the current line output', function () {
    $path = storage_path('logs/events-format-test.log');
    @unlink($path);

    config([
        'logging.channels.events_line_test' => [
            ...loggingConfigWith(['LOG_FORMAT' => 'line'])['channels']['events'],
            'driver' => 'single',
            'path' => $path,
        ],
    ]);

    Log::channel('events_line_test')->info('campaign.started', ['campaign_id' => 7]);

    $contents = (string) file_get_contents($path);
    @unlink($path);

    expect($contents)->toMatch('/^\[\d{4}-\d{2}-\d{2}T[\d:.]+\+[\d:]+\] .*\.INFO: campaign\.started \{"campaign_id":7\}/');
});
