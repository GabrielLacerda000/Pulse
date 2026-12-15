<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

it('records nothing unless Telescope is explicitly turned on', function () {
    $previousEnv = $_ENV['TELESCOPE_ENABLED'] ?? null;
    $previousServer = $_SERVER['TELESCOPE_ENABLED'] ?? null;
    $previousGetenv = getenv('TELESCOPE_ENABLED');

    unset($_ENV['TELESCOPE_ENABLED'], $_SERVER['TELESCOPE_ENABLED']);
    putenv('TELESCOPE_ENABLED');

    try {
        $config = require config_path('telescope.php');
    } finally {
        if ($previousEnv !== null) {
            $_ENV['TELESCOPE_ENABLED'] = $previousEnv;
        }

        if ($previousServer !== null) {
            $_SERVER['TELESCOPE_ENABLED'] = $previousServer;
        }

        if ($previousGetenv !== false) {
            putenv('TELESCOPE_ENABLED='.$previousGetenv);
        }
    }

    expect($config['enabled'])->toBeFalse();
});

it('schedules the pruning of old Telescope entries', function () {
    $commands = collect(app(Schedule::class)->events())
        ->map(fn (Event $event): string => $event->command);

    expect($commands->contains(fn (string $command): bool => str_contains($command, 'telescope:prune')))->toBeTrue();
});
