<?php

namespace App\Http\Controllers;

use App\Actions\ListDueFollowUpsAction;
use App\Enums\FollowUpBatchStatus;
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
    public function index(ListDueFollowUpsAction $listDueFollowUps, SendGuard $guard): Response
    {
        $userId = (int) Auth::id();

        return Inertia::render('follow-ups/Index', [
            'followUps' => $listDueFollowUps->execute($userId),
            'dailyLimit' => FollowUpSetting::forUser($userId)->daily_limit,
            'blockedReason' => $guard->running($userId)?->blockedMessage(),
            'runningBatch' => FollowUpBatch::query()->where('status', FollowUpBatchStatus::RUNNING)->first()?->progressCounts(),
        ]);
    }
}
