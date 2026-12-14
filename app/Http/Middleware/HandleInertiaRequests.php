<?php

namespace App\Http\Middleware;

use App\Models\Conversation;
use App\Services\PulseWppClient;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            // Hides the WhatsApp menu and card from who cannot use them.
            'ownsWhatsAppConnection' => fn (): bool => $request->user() !== null
                && app(PulseWppClient::class)->ownsConnection($request->user()->id),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // The menu counter. Sent on partial reloads too, so polling pages keep it fresh.
            'attentionCount' => Inertia::always(fn (): int => $request->user() === null
                ? 0
                : Conversation::query()->where('user_id', $request->user()->id)->needingAttention()->count()),
        ];
    }
}
