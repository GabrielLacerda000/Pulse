<?php

namespace App\Enums;

/**
 * Why a CampaignRecipient was never attempted. Recipients skipped before this
 * was kept have none: they were all Opt-outs.
 */
enum CampaignRecipientSkipReason: string
{
    case OPT_OUT = 'opt_out';
    /** Another recipient of the Campaign has the same number. */
    case REPEATED_NUMBER = 'repeated_number';
}
