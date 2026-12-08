import type { WhatsAppConnectionStatus } from '@/types';

export const WHATSAPP_STATUS_LABELS: Record<WhatsAppConnectionStatus, string> =
    {
        disconnected: 'Desconectado',
        connecting: 'Conectando...',
        qr_required: 'Aguardando leitura do QR Code',
        connected: 'Conectado',
        logged_out: 'Sessão encerrada',
    };

export const WHATSAPP_STATUS_DOT_CLASSES: Record<
    WhatsAppConnectionStatus,
    string
> = {
    connected: 'bg-green-500',
    connecting: 'bg-yellow-500',
    qr_required: 'bg-blue-500',
    disconnected: 'bg-muted-foreground',
    logged_out: 'bg-red-500',
};
