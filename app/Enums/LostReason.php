<?php

namespace App\Enums;

/**
 * Why Pulse moved a Lead to `lost`. One lost by hand has none.
 */
enum LostReason: string
{
    /** Never answered any step of the Cadence. */
    case NO_REPLY = 'no_reply';
}
