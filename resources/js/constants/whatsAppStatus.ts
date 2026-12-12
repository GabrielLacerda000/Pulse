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
    connected: 'bg-success',
    connecting: 'bg-attention',
    qr_required: 'bg-primary',
    disconnected: 'bg-muted-foreground',
    logged_out: 'bg-destructive',
};
