<?php

namespace App\Enums;

/**
 * The outcome of one Follow-up within a batch. `processing` is the claim that
 * prevents double sends and is shown as pending.
 */
enum FollowUpStatus: string
{
    case PENDING = 'pending';
    case PROCESSING = 'processing';
    case SENT = 'sent';
    case FAILED = 'failed';
    /** Never attempted: no longer due by its turn, or the batch was aborted. */
    case SKIPPED = 'skipped';
}
