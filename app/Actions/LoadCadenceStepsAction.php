<?php

namespace App\Actions;

use App\Models\CadenceStep;
use Illuminate\Support\Collection;

/**
 * A User's Cadence steps ordered by day. A User that never edited them gets the
 * defaults, stored on first use.
 */
final class LoadCadenceStepsAction
{
    private const array DEFAULT_STEPS = [
        3 => 'Olá {nome}! Passando para saber se você conseguiu ver minha mensagem.',
        5 => 'Oi {nome}, tudo bem? Posso te explicar rapidinho como funciona?',
        9 => '{nome}, ainda faz sentido conversarmos sobre isso?',
        14 => 'Olá {nome}! Esta é minha última mensagem por aqui. Se quiser retomar, é só responder.',
    ];

    /**
     * @return Collection<int, CadenceStep>
     */
    public function execute(int $userId): Collection
    {
        $query = CadenceStep::query()->where('user_id', $userId)->orderBy('day');
        $steps = (clone $query)->get();

        if ($steps->isNotEmpty()) {
            return $steps->toBase();
        }

        foreach (self::DEFAULT_STEPS as $day => $content) {
            CadenceStep::query()->createOrFirst(['user_id' => $userId, 'day' => $day], ['content' => $content]);
        }

        return $query->get()->toBase();
    }
}
