<?php

namespace App\Enums;

enum PulseWppErrorCode: string
{
    case UNAUTHORIZED = 'UNAUTHORIZED';
    case INVALID_REQUEST = 'INVALID_REQUEST';
    case WHATSAPP_NOT_CONNECTED = 'WHATSAPP_NOT_CONNECTED';
    case WHATSAPP_AUTH_REQUIRED = 'WHATSAPP_AUTH_REQUIRED';
    case MESSAGE_SEND_FAILED = 'MESSAGE_SEND_FAILED';
    case MESSAGE_SEND_UNCONFIRMED = 'MESSAGE_SEND_UNCONFIRMED';
    case PROVIDER_UNAVAILABLE = 'PROVIDER_UNAVAILABLE';
    case PROVIDER_UNREACHABLE = 'PROVIDER_UNREACHABLE';
    case INTERNAL_ERROR = 'INTERNAL_ERROR';
    // Pulse's own: the gateway belongs to another User.
    case NOT_GATEWAY_OWNER = 'NOT_GATEWAY_OWNER';
    // Pulse's own: not attempted, the gateway had stopped confirming.
    case SEND_INTERRUPTED = 'SEND_INTERRUPTED';
}
