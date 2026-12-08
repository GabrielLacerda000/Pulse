<?php

namespace App\Concerns;

trait SendDelayValidationRules
{
    /**
     * The floor below which delay_min_seconds/delay_max_seconds cannot go,
     * to keep sends from firing off in an unrealistic, bot-like burst.
     */
    private const int MIN_DELAY_SECONDS = 30;

    /**
     * Rules for the random interval between the messages of a bulk send.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function sendDelayRules(): array
    {
        return [
            'delay_min_seconds' => ['required', 'integer', 'min:'.self::MIN_DELAY_SECONDS],
            'delay_max_seconds' => ['required', 'integer', 'min:'.self::MIN_DELAY_SECONDS, 'gte:delay_min_seconds'],
        ];
    }
}
