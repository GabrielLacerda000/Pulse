<?php

namespace App\Enums;

/**
 * Why Pulse itself asks for the User, without the Agent having said anything to
 * the Lead.
 */
enum AttentionTrigger: string
{
    case AUDIO = 'audio';
    case IMAGE = 'image';
    case UNREADABLE = 'unreadable';
    case AI_FAILURE = 'ai_failure';
    case NOT_CONFIGURED = 'not_configured';
    case LOOP_LIMIT = 'loop_limit';
    case LATE_DELIVERY = 'late_delivery';
    case STALE_MESSAGE = 'stale_message';
    case INTERRUPTED = 'interrupted';
    case UNCONFIRMED_REPLY = 'unconfirmed_reply';
    case SEND_FAILED = 'send_failed';
    case OPTED_OUT = 'opted_out';

    /** Agent replies a Conversation may get within an hour, against bot loops. */
    public const int HOURLY_REPLY_LIMIT = 10;

    /**
     * What the User reads.
     */
    public function reason(): string
    {
        return match ($this) {
            self::AUDIO => 'O Lead enviou um áudio.',
            self::IMAGE => 'O Lead enviou uma imagem.',
            self::UNREADABLE => 'O Lead enviou um anexo sem texto.',
            self::AI_FAILURE => 'A IA não conseguiu responder.',
            self::NOT_CONFIGURED => 'O Agente não está configurado: salve o provedor, o modelo e a chave.',
            self::LOOP_LIMIT => 'O Agente respondeu '.self::HOURLY_REPLY_LIMIT.' vezes nesta conversa em menos de 1 hora.',
            self::LATE_DELIVERY => 'Uma mensagem do Lead chegou com mais de 1 hora de atraso.',
            self::STALE_MESSAGE => 'Uma mensagem do Lead esperou tempo demais para ser respondida.',
            self::INTERRUPTED => 'O Agente não conseguiu concluir a resposta.',
            self::UNCONFIRMED_REPLY => 'A resposta do Agente pode não ter sido enviada. Confira no WhatsApp antes de reenviar.',
            self::SEND_FAILED => 'A resposta do Agente não foi enviada pelo WhatsApp.',
            self::OPTED_OUT => 'Este número pediu para não receber mensagens (opt-out). O Agente não responde.',
        };
    }
}
