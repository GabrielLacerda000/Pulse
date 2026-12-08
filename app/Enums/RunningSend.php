<?php

namespace App\Enums;

/**
 * A bulk send in progress. Only one may run at a time per User.
 */
enum RunningSend: string
{
    case CAMPAIGN = 'campaign';
    case FOLLOW_UP_BATCH = 'follow_up_batch';

    /**
     * Why another bulk send cannot start, shown to the user.
     */
    public function blockedMessage(): string
    {
        return match ($this) {
            self::CAMPAIGN => __('Você já tem uma campanha em andamento. Aguarde ela terminar antes de iniciar outro envio.'),
            self::FOLLOW_UP_BATCH => __('Há um envio de follow-ups em andamento. Aguarde ele terminar antes de iniciar outro envio.'),
        };
    }
}
