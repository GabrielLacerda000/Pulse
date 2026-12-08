<?php

namespace App\Enums;

/**
 * Why a Lead is `lost`. One dragged there by hand has none.
 */
enum LostReason: string
{
    /** Never answered any step of the Cadence. */
    case NO_REPLY = 'no_reply';
    /** Asked to stop being messaged, see App\Models\OptOut. */
    case OPT_OUT = 'opt_out';
}
