<?php

afterEach(function () {
    unset($_SERVER['TRUSTED_PROXIES']);
});

/**
 * Reads the config file again instead of rebooting the app: a reboot reloads
 * .env, and a TRUSTED_PROXIES line there would overwrite the value under test.
 */
function trustProxiesFromEnv(string $value): void
{
    $_SERVER['TRUSTED_PROXIES'] = $value;

    config(['trustedproxy' => require config_path('trustedproxy.php')]);
}

/** The login redirect carries the scheme Laravel believes the visitor used. */
function loginRedirectThroughProxy(string $proxyIp): ?string
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $proxyIp])
        ->get('/dashboard', ['X-Forwarded-Proto' => 'https'])
        ->headers->get('Location');
}

test('a proxy listed in TRUSTED_PROXIES is believed about HTTPS', function (string $trusted) {
    trustProxiesFromEnv($trusted);

    expect(loginRedirectThroughProxy('10.0.0.5'))->toStartWith('https://');
})->with([
    'any proxy' => '*',
    'its subnet' => '10.0.0.0/8',
    'a list of addresses' => '192.168.0.1, 10.0.0.5',
]);

test('any other sender cannot claim HTTPS', function (string $trusted) {
    trustProxiesFromEnv($trusted);

    expect(loginRedirectThroughProxy('203.0.113.9'))->toStartWith('http://');
})->with([
    'nothing configured' => '',
    'outside the list' => '10.0.0.0/8',
]);
