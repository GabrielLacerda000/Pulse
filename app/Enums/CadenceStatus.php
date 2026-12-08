<?php

namespace App\Enums;

/**
 * Where a Lead stands in the Cadence. A Lead that never entered has no
 * LeadCadence at all.
 */
enum CadenceStatus: string
{
    case ACTIVE = 'active';
    case REPLIED = 'replied';
    case REMOVED = 'removed';
    /** The Lead was won or lost. */
    case CLOSED = 'closed';
}
