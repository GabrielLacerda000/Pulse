<?php

namespace App\Enums;

/**
 * Where pulse-wpp says a message was written. Not reliable for telling Pulse's
 * own echoes apart: the message id is.
 */
enum MessageOrigin: string
{
    case GATEWAY_API = 'gatewayApi';
    case PHONE = 'phone';
}
