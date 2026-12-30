<?php

use App\Actions\RenderMessageTemplateAction;
use App\Enums\CampaignStatus;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\Lead;
use App\Models\OptOut;
use App\Models\User;
use App\Services\PulseWppClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    Queue::fake();
    Http::preventStrayRequests();
    Http::fake([
        'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected']),
        'pulse-wpp.test/messages' => fn () => Http::response(['success' => true, 'messageId' => '3EB0'.Str::random(16)]),
    ]);
});

/**
 * Creates and starts a Campaign to one Lead per phone, then works through
 * every job it queues.
 *
 * @param  list<string>  $phones
 */
function runCampaignTo(array $phones): Campaign
{
    $leadIds = array_map(fn (string $phone): int => Lead::factory()->create(['phone' => $phone])->id, $phones);

    test()->post(route('campaigns.store'), [
        'name' => 'Repetidos',
        'lead_ids' => $leadIds,
        'messages' => ['Olá {nome}'],
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 90,
        'start' => true,
    ])->assertSessionHasNoErrors();

    for ($next = 0; $next < count($jobs = Queue::pushed(SendCampaignRecipientJob::class)); $next++) {
        $jobs[$next]->handle(app(PulseWppClient::class), app(RenderMessageTemplateAction::class));
    }

    return Campaign::query()->sole();
}

function gatewaySends(): int
{
    return Http::recorded(fn ($request) => str_ends_with($request->url(), '/messages'))->count();
}

test('two Leads with the same number get one send', function () {
    $campaign = runCampaignTo(['(82) 99999-8888', '82999998888']);

    expect(gatewaySends())->toBe(1);
    $this->get(route('campaigns.show', $campaign))->assertInertia(fn ($page) => $page
        ->where('recipients.data.0.status', 'sent')
        ->where('recipients.data.1.status', 'skipped')
        ->where('recipients.data.1.skip_reason', 'repeated_number'));
});

test('a number written with and without the ninth digit is the same number', function () {
    runCampaignTo(['(82) 99999-8888', '(82) 9999-8888']);

    expect(gatewaySends())->toBe(1);
});

test('the Campaign completes and its progress counts the repeated recipient apart', function () {
    $campaign = runCampaignTo(['(82) 99999-8888', '(82) 99999-8888', '(82) 98888-7777']);

    expect(gatewaySends())->toBe(2)
        ->and($campaign->status)->toBe(CampaignStatus::COMPLETED);
    $this->get(route('campaigns.show', $campaign))->assertInertia(fn ($page) => $page
        ->where('progress.sent', 2)
        ->where('progress.failed', 0)
        ->where('progress.skipped', 1)
        ->where('progress.repeated', 1)
        ->where('progress.pending', 0)
        ->where('progress.total', 3));
});

test('a repeated number that opted out is skipped for the Opt-out', function () {
    $leadIds = Lead::factory()->count(2)->create(['phone' => '(82) 99999-8888'])->modelKeys();
    $this->post(route('campaigns.store'), [
        'name' => 'Repetidos',
        'lead_ids' => $leadIds,
        'messages' => ['Olá'],
        'delay_min_seconds' => 30,
        'delay_max_seconds' => 90,
    ]);
    OptOut::factory()->create(['user_id' => auth()->id(), 'phone' => '558299998888']);
    $campaign = Campaign::query()->sole();

    $this->post(route('campaigns.start', $campaign));

    expect(gatewaySends())->toBe(0);
    $this->get(route('campaigns.show', $campaign))->assertInertia(fn ($page) => $page
        ->where('recipients.data.0.skip_reason', 'opt_out')
        ->where('recipients.data.1.skip_reason', 'opt_out')
        ->where('progress.repeated', 0));
});
