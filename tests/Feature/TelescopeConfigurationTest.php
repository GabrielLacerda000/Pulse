<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Env;

it('records nothing unless Telescope is explicitly turned on', function () {
    $previous = Env::get('TELESCOPE_ENABLED');

    unset($_ENV['TELESCOPE_ENABLED'], $_SERVER['TELESCOPE_ENABLED']);
    putenv('TELESCOPE_ENABLED');

    $config = require config_path('telescope.php');

    if ($previous !== null) {
        $_ENV['TELESCOPE_ENABLED'] = $_SERVER['TELESCOPE_ENABLED'] = $previous;
        putenv('TELESCOPE_ENABLED='.var_export($previous, true));
    }

    expect($config['enabled'])->toBeFalse();
});

it('schedules the pruning of old Telescope entries', function () {
    $commands = collect(app(Schedule::class)->events())
        ->map(fn (Event $event): string => $event->command);

    expect($commands->contains(fn (string $command): bool => str_contains($command, 'telescope:prune')))->toBeTrue();
});
