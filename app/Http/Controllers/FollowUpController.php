<?php

namespace App\Http\Controllers;

use App\Actions\HasInterruptedSendTodayAction;
use App\Actions\ListDueFollowUpsAction;
use App\Http\Requests\StoreFollowUpBatchRequest;
use App\Models\FollowUpBatch;
use App\Models\FollowUpSetting;
use App\Services\SendGuard;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class FollowUpController extends Controller
{
    /**
     * Display today's and overdue Follow-ups.
     */
    public function index(
        ListDueFollowUpsAction $listDueFollowUps,
        SendGuard $guard,
        HasInterruptedSendTodayAction $hasInterruptedSendToday,
    ): Response {
        $userId = (int) Auth::id();

        return Inertia::render('follow-ups/Index', [
            'followUps' => $listDueFollowUps->execute($userId),
            'delaySeconds' => [
                'floor' => StoreFollowUpBatchRequest::MIN_DELAY_SECONDS,
                'min' => FollowUpBatch::DEFAULT_DELAY_MIN_SECONDS,
                'max' => FollowUpBatch::DEFAULT_DELAY_MAX_SECONDS,
            ],
            'dailyLimit' => FollowUpSetting::forUser($userId)->daily_limit,
            'blockedReason' => $guard->blockedReason($userId),
            'wasSendInterruptedToday' => $hasInterruptedSendToday->execute($userId),
            'runningBatch' => $guard->runningFollowUpBatch($userId)?->progressCounts(),
        ]);
    }
}
