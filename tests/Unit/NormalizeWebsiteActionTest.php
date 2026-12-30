<?php

use App\Actions\NormalizeWebsiteAction;

test('it completes only addresses missing the scheme', function (?string $website, ?string $expected) {
    expect((new NormalizeWebsiteAction)->execute($website))->toBe($expected);
})->with([
    'bare domain' => ['exemplo.com', 'https://exemplo.com'],
    'path' => ['www.exemplo.com.br/loja', 'https://www.exemplo.com.br/loja'],
    'already http' => ['http://exemplo.com', 'http://exemplo.com'],
    'free text' => ['não tem', 'não tem'],
    'single word' => ['nenhum', 'nenhum'],
    'other scheme' => ['mailto:a@b.com', 'mailto:a@b.com'],
    'empty' => [null, null],
]);
