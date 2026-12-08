<?php

namespace App\Enums;

enum MessageType: string
{
    case TEXT = 'text';
    case AUDIO = 'audio';
    case IMAGE = 'image';
    case OTHER = 'other';

    /**
     * What stands in for content Pulse cannot show, or null for plain text.
     */
    public function mediaLabel(MessageDirection $direction): ?string
    {
        $isInbound = $direction === MessageDirection::INBOUND;

        return match ($this) {
            self::TEXT => null,
            self::AUDIO => $isInbound ? 'Áudio recebido' : 'Áudio enviado',
            self::IMAGE => $isInbound ? 'Imagem recebida' : 'Imagem enviada',
            self::OTHER => $isInbound ? 'Anexo recebido' : 'Anexo enviado',
        };
    }
}
