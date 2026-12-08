<?php

namespace App\Enums;

enum FollowUpBatchStatus: string
{
    case RUNNING = 'running';
    case COMPLETED = 'completed';
    /** Aborted mid-run, e.g. the WhatsApp session logged out. */
    case FAILED = 'failed';
}
