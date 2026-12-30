<?php

namespace App\Actions;

use App\Enums\PulseWppErrorCode;
use App\Models\CampaignRecipient;
use App\Models\FollowUp;

/**
 * Whether a Campaign or a Follow-up batch of the User stopped today because the
 * gateway stopped confirming. Automatic sending waits for the next day.
 */
final class HasInterruptedSendTodayAction
{
    public function execute(int $userId): bool
    {
        $since = FollowUp::startOfBusinessDay();

        return FollowUp::query()
            ->whereHas('batch', fn ($query) => $query->where('user_id', $userId))
            ->where('error_code', PulseWppErrorCode::SEND_INTERRUPTED)
            ->where('updated_at', '>=', $since)
            ->exists()
            || CampaignRecipient::query()
                ->whereHas('campaign', fn ($query) => $query->where('user_id', $userId))
                ->where('error_code', PulseWppErrorCode::SEND_INTERRUPTED)
                ->where('updated_at', '>=', $since)
                ->exists();
    }
}
