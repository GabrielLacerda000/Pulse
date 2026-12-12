<?php

use Illuminate\Support\Facades\Route;

test('a 404 renders the custom error page outside local/testing', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $response = $this->get('/route-that-does-not-exist');

    $response->assertNotFound();
    $response->assertInertia(fn ($page) => $page
        ->component('Error')
        ->where('status', 404));
});

test('the error page offers a reload only when the failed request was a GET', function (string $method, bool $canReload) {
    $this->app->detectEnvironment(fn () => 'production');
    Route::middleware('web')->match(['get', 'post'], '/_test/failure', fn () => abort(503));

    $response = $this->call($method, '/_test/failure');

    $response->assertInertia(fn ($page) => $page
        ->component('Error')
        ->where('canReload', $canReload));
})->with([
    'GET' => ['GET', true],
    'POST' => ['POST', false],
]);
