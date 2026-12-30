<?php

use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Jobs\SendCampaignRecipientJob;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\CampaignRecipient;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('campaigns.index'));

    $response->assertRedirect(route('login'));
});

describe('as an authenticated user', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('a campaign created without an explicit user is owned by the acting user', function () {
        $campaign = Campaign::factory()->create();

        expect($campaign->user_id)->toBe(auth()->id());
    });

    test('a user cannot see another user\'s campaigns through normal queries', function () {
        Campaign::factory()->count(2)->create(['user_id' => User::factory()->create()->id]);
        $own = Campaign::factory()->create();

        $campaigns = Campaign::all();

        expect($campaigns)->toHaveCount(1);
        expect($campaigns->first()->id)->toBe($own->id);
    });

    test('campaigns index lists only the user\'s own campaigns', function () {
        Campaign::factory()->count(2)->create(['user_id' => User::factory()->create()->id]);
        Campaign::factory()->create();

        $response = $this->get(route('campaigns.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Index')
            ->has('campaigns.data', 1)
        );
    });

    test('campaigns index filters by name search', function () {
        Campaign::factory()->create(['name' => 'Campanha de lançamento']);
        Campaign::factory()->create(['name' => 'Outra campanha']);

        $response = $this->get(route('campaigns.index', ['search' => 'lançamento']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Index')
            ->has('campaigns.data', 1)
            ->where('campaigns.data.0.name', 'Campanha de lançamento')
        );
    });

    test('campaigns index filters by status', function () {
        Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);
        Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);

        $response = $this->get(route('campaigns.index', ['status' => 'completed']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Index')
            ->has('campaigns.data', 1)
            ->where('campaigns.data.0.status', 'completed')
        );
    });

    test('campaigns index combines search and status filters', function () {
        Campaign::factory()->create(['name' => 'Campanha X', 'status' => CampaignStatus::DRAFT]);
        Campaign::factory()->create(['name' => 'Campanha X', 'status' => CampaignStatus::COMPLETED]);
        Campaign::factory()->create(['name' => 'Outra', 'status' => CampaignStatus::DRAFT]);

        $response = $this->get(route('campaigns.index', ['search' => 'Campanha X', 'status' => 'draft']));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Index')
            ->has('campaigns.data', 1)
        );
    });

    test('campaigns index with no filters returns all the user\'s campaigns, most recent first', function () {
        Campaign::factory()->create(['name' => 'Primeira', 'created_at' => now()->subMinute()]);
        Campaign::factory()->create(['name' => 'Segunda', 'created_at' => now()]);

        $response = $this->get(route('campaigns.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Index')
            ->has('campaigns.data', 2)
            ->where('campaigns.data.0.name', 'Segunda')
        );
    });

    test('the create page only lists leads whose phone is valid for WhatsApp', function () {
        $withPhone = Lead::factory()->create(['phone' => '5581999999999']);
        Lead::factory()->create(['phone' => null]);
        Lead::factory()->create(['phone' => '123']);

        $response = $this->get(route('campaigns.create'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Create')
            ->has('leads', 1)
            ->where('leads.0.id', $withPhone->id)
        );
    });

    test('the create page does not load leads without a reachable number', function () {
        $reachable = Lead::factory()->create(['phone' => '5581999999999']);
        Lead::factory()->create(['phone' => null]);
        Lead::factory()->create(['phone' => '123']);
        Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '5581988888888']);

        $retrieved = [];
        Lead::retrieved(function (Lead $lead) use (&$retrieved): void {
            $retrieved[] = $lead->id;
        });

        $this->get(route('campaigns.create'))
            ->assertInertia(fn ($page) => $page->has('leads', 1)->where('leads.0.id', $reachable->id));

        expect($retrieved)->toBe([$reachable->id]);
    });

    test('a user can create a campaign with a lead snapshot and message pool', function () {
        $leadOne = Lead::factory()->create(['phone' => '5581999999999', 'company_name' => 'Empresa Um']);
        $leadTwo = Lead::factory()->create(['phone' => '5581988888888', 'company_name' => 'Empresa Dois']);

        $data = [
            'name' => 'Campanha de lançamento',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 90,
            'lead_ids' => [$leadOne->id, $leadTwo->id],
            'messages' => ['Olá {nome}, tudo bem?', 'Oi {nome}, vi sua empresa em {cidade}.'],
        ];

        $response = $this->post(route('campaigns.store'), $data);

        $response->assertRedirect(route('campaigns.index'));

        $campaign = Campaign::firstWhere('name', 'Campanha de lançamento');
        expect($campaign)->not->toBeNull();
        expect($campaign->status)->toBe(CampaignStatus::DRAFT);
        expect($campaign->delay_min_seconds)->toBe(30);
        expect($campaign->delay_max_seconds)->toBe(90);
        expect($campaign->user_id)->toBe(auth()->id());

        expect($campaign->messages)->toHaveCount(2);
        expect($campaign->messages->pluck('content')->all())->toBe($data['messages']);

        expect($campaign->recipients)->toHaveCount(2);
        $campaign->recipients->each(function ($recipient) {
            expect($recipient->status)->toBe(CampaignRecipientStatus::PENDING);
        });
        expect($campaign->recipients->pluck('lead_id')->sort()->values()->all())
            ->toBe([$leadOne->id, $leadTwo->id]);
        expect($campaign->recipients->firstWhere('lead_id', $leadOne->id)->company_name)->toBe('Empresa Um');
    });

    test('the recipient snapshot is independent of later Lead changes', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999', 'company_name' => 'Nome Original']);

        $this->post(route('campaigns.store'), [
            'name' => 'Campanha',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá!'],
        ]);

        $recipient = Campaign::firstWhere('name', 'Campanha')->recipients->first();

        $lead->update(['company_name' => 'Nome Alterado']);

        expect($recipient->fresh()->company_name)->toBe('Nome Original');
    });

    test('creating a campaign requires name, delays, leads and messages', function () {
        $response = $this->post(route('campaigns.store'), []);

        $response->assertInvalid(['name', 'delay_min_seconds', 'delay_max_seconds', 'lead_ids', 'messages']);
    });

    test('delay_min_seconds and delay_max_seconds must respect the minimum floor', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999']);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Campanha',
            'delay_min_seconds' => 1,
            'delay_max_seconds' => 5,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá!'],
        ]);

        $response->assertInvalid(['delay_min_seconds', 'delay_max_seconds']);
    });

    test('delay_max_seconds must be greater than or equal to delay_min_seconds', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999']);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Campanha',
            'delay_min_seconds' => 90,
            'delay_max_seconds' => 30,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá!'],
        ]);

        $response->assertInvalid(['delay_max_seconds']);
    });

    test('a lead without a valid WhatsApp phone cannot be selected', function () {
        $lead = Lead::factory()->create(['phone' => null]);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Campanha',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá!'],
        ]);

        $response->assertInvalid(['lead_ids.0']);
    });

    test('a lead belonging to another user cannot be selected', function () {
        $otherLead = Lead::factory()->create([
            'user_id' => User::factory()->create()->id,
            'phone' => '5581999999999',
        ]);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Campanha',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
            'lead_ids' => [$otherLead->id],
            'messages' => ['Olá!'],
        ]);

        $response->assertInvalid(['lead_ids.0']);
    });

    test('duplicate lead_ids are rejected instead of producing duplicate recipients', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999']);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Campanha',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
            'lead_ids' => [$lead->id, $lead->id],
            'messages' => ['Olá!'],
        ]);

        $response->assertInvalid(['lead_ids.0', 'lead_ids.1']);
        expect(Campaign::firstWhere('name', 'Campanha'))->toBeNull();
    });

    test('campaigns index reports final send/fail counts', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::FAILED]);

        $response = $this->get(route('campaigns.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Index')
            ->where('campaigns.data.0.recipients_count', 3)
            ->where('campaigns.data.0.sent_count', 2)
            ->where('campaigns.data.0.failed_count', 1)
        );
    });

    test('a draft campaign can be viewed for editing', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999']);
        $campaign = Campaign::factory()->create(['name' => 'Original']);
        CampaignMessage::factory()->create(['campaign_id' => $campaign->id, 'content' => 'Olá!']);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $lead->id]);

        $response = $this->get(route('campaigns.edit', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Edit')
            ->where('campaign.id', $campaign->id)
            ->where('campaign.name', 'Original')
            ->where('campaign.messages.0', 'Olá!')
            ->where('campaign.lead_ids.0', $lead->id)
        );
    });

    test('a draft campaign can be updated', function () {
        $oldLead = Lead::factory()->create(['phone' => '5581999999999']);
        $newLead = Lead::factory()->create(['phone' => '5581988888888']);
        $campaign = Campaign::factory()->create(['name' => 'Original']);
        CampaignMessage::factory()->create(['campaign_id' => $campaign->id]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'lead_id' => $oldLead->id]);

        $response = $this->put(route('campaigns.update', $campaign), [
            'name' => 'Atualizada',
            'delay_min_seconds' => 45,
            'delay_max_seconds' => 100,
            'lead_ids' => [$newLead->id],
            'messages' => ['Nova mensagem'],
        ]);

        $response->assertRedirect(route('campaigns.index'));

        $campaign->refresh();
        expect($campaign->name)->toBe('Atualizada');
        expect($campaign->delay_min_seconds)->toBe(45);
        expect($campaign->delay_max_seconds)->toBe(100);
        expect($campaign->messages)->toHaveCount(1);
        expect($campaign->messages->first()->content)->toBe('Nova mensagem');
        expect($campaign->recipients)->toHaveCount(1);
        expect($campaign->recipients->first()->lead_id)->toBe($newLead->id);
    });

    test('a draft campaign can be deleted', function () {
        $campaign = Campaign::factory()->create();

        $response = $this->delete(route('campaigns.destroy', $campaign));

        $response->assertRedirect(route('campaigns.index'));
        expect(Campaign::find($campaign->id))->toBeNull();
    });

    test('a completed campaign can be deleted', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);

        $response = $this->delete(route('campaigns.destroy', $campaign));

        $response->assertRedirect(route('campaigns.index'));
        expect(Campaign::find($campaign->id))->toBeNull();
    });

    test('a failed campaign can be deleted', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::FAILED]);

        $response = $this->delete(route('campaigns.destroy', $campaign));

        $response->assertRedirect(route('campaigns.index'));
        expect(Campaign::find($campaign->id))->toBeNull();
    });

    test('a running campaign cannot be edited', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

        $response = $this->get(route('campaigns.edit', $campaign));

        $response->assertForbidden();
    });

    test('a running campaign cannot be updated', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999']);
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING, 'name' => 'Original']);

        $response = $this->put(route('campaigns.update', $campaign), [
            'name' => 'Tentativa',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 60,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá!'],
        ]);

        $response->assertForbidden();
        expect($campaign->fresh()->name)->toBe('Original');
    });

    test('a running campaign cannot be deleted', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

        $response = $this->delete(route('campaigns.destroy', $campaign));

        $response->assertForbidden();
        expect(Campaign::find($campaign->id))->not->toBeNull();
    });

    test('starting a campaign from its own page returns to that page', function () {
        Queue::fake();
        Http::fake([
            'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected', 'phone' => '5582999999999']),
        ]);
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

        $response = $this->post(route('campaigns.start', $campaign), ['return_to' => 'show']);

        $response->assertRedirect(route('campaigns.show', $campaign));
        expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);
    });

    test('the campaign page tells whether starting is blocked', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);

        $this->get(route('campaigns.show', $campaign))
            ->assertInertia(fn ($page) => $page->has('startBlockedReason'));
    });

    test('starting a draft campaign dispatches the sender job and marks it running', function () {
        Queue::fake();
        Http::fake([
            'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected', 'phone' => '5582999999999']),
        ]);
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT, 'name' => 'Lançamento']);
        $recipient = CampaignRecipient::factory()->create(['campaign_id' => $campaign->id]);

        $response = $this->post(route('campaigns.start', $campaign));

        $response->assertRedirect(route('campaigns.index'));
        $response->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Campanha "Lançamento" iniciada.']);
        expect($campaign->fresh()->status)->toBe(CampaignStatus::RUNNING);
        expect($campaign->fresh()->started_at)->not->toBeNull();
        Queue::assertPushed(SendCampaignRecipientJob::class, fn ($job) => $job->recipient->is($recipient));
    });

    test('starting a campaign is blocked while another owned campaign is already running', function () {
        Queue::fake();
        Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
        $draft = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);

        $response = $this->post(route('campaigns.start', $draft));

        $response->assertRedirect(route('campaigns.index'));
        $response->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Você já tem uma campanha em andamento. Aguarde ela terminar antes de iniciar outro envio.']);
        expect($draft->fresh()->status)->toBe(CampaignStatus::DRAFT);
        Queue::assertNotPushed(SendCampaignRecipientJob::class);
    });

    test('starting a campaign is blocked when whatsapp is not connected', function () {
        Queue::fake();
        Http::fake([
            'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'disconnected']),
        ]);
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);

        $response = $this->post(route('campaigns.start', $campaign));

        $response->assertRedirect(route('campaigns.index'));
        $response->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Conecte o WhatsApp antes de iniciar a campanha.']);
        expect($campaign->fresh()->status)->toBe(CampaignStatus::DRAFT);
        Queue::assertNotPushed(SendCampaignRecipientJob::class);
    });

    test('starting a campaign is blocked when pulse-wpp is unreachable', function () {
        Queue::fake();
        Http::fake([
            'pulse-wpp.test/whatsapp/status' => Http::response([
                'success' => false,
                'error' => ['code' => 'PROVIDER_UNAVAILABLE', 'message' => 'error: PROVIDER_UNAVAILABLE'],
            ], 503),
        ]);
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);

        $response = $this->post(route('campaigns.start', $campaign));

        $response->assertRedirect(route('campaigns.index'));
        $response->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Conecte o WhatsApp antes de iniciar a campanha.']);
        expect($campaign->fresh()->status)->toBe(CampaignStatus::DRAFT);
        Queue::assertNotPushed(SendCampaignRecipientJob::class);
    });

    test('the show page carries the recipient counters and status of a running campaign', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
        CampaignRecipient::factory()->count(2)->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::FAILED]);
        CampaignRecipient::factory()->count(3)->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PENDING]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('progress', [
                'sent' => 2,
                'failed' => 1,
                'unconfirmed' => 0,
                'skipped' => 0,
                'repeated' => 0,
                'pending' => 3,
                'total' => 6,
                'status' => 'running',
            ])
        );
    });

    test('the show page folds a processing recipient into the pending count', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PENDING]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('progress', [
                'sent' => 1,
                'failed' => 0,
                'unconfirmed' => 0,
                'skipped' => 0,
                'repeated' => 0,
                'pending' => 2,
                'total' => 3,
                'status' => 'running',
            ])
        );
    });

    test('the show page reflects a campaign with no recipients', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::DRAFT]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->where('progress', [
                'sent' => 0,
                'failed' => 0,
                'unconfirmed' => 0,
                'skipped' => 0,
                'repeated' => 0,
                'pending' => 0,
                'total' => 0,
                'status' => 'draft',
            ])
        );
    });

    test('a running campaign show page renders without the final summary', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING, 'name' => 'Lançamento']);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PENDING]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Show')
            ->where('campaign.status', 'running')
            ->where('progress.sent', 1)
            ->where('progress.pending', 1)
            ->where('progress.total', 2)
            ->where('failedRecipients', [])
        );
    });

    test('a completed campaign show page renders the final summary with failed recipient error codes', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::COMPLETED, 'name' => 'Lançamento']);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create([
            'campaign_id' => $campaign->id,
            'status' => CampaignRecipientStatus::FAILED,
            'error_code' => 'MESSAGE_SEND_FAILED',
        ]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Show')
            ->where('campaign.status', 'completed')
            ->where('progress.sent', 1)
            ->where('progress.failed', 1)
            ->has('failedRecipients', 1)
            ->where('failedRecipients.0.error_code', 'MESSAGE_SEND_FAILED')
        );
    });

    test('a failed campaign show page renders the final summary', function () {
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::FAILED]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Show')
            ->where('campaign.status', 'failed')
        );
    });

    test('a completed campaign show page exposes whether it can be retried', function () {
        $completedWithoutFailures = Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);
        CampaignRecipient::factory()->create(['campaign_id' => $completedWithoutFailures->id, 'status' => CampaignRecipientStatus::SENT]);

        $completedWithFailures = Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);
        CampaignRecipient::factory()->create(['campaign_id' => $completedWithFailures->id, 'status' => CampaignRecipientStatus::FAILED]);

        $running = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);
        CampaignRecipient::factory()->create(['campaign_id' => $running->id, 'status' => CampaignRecipientStatus::FAILED]);

        $this->get(route('campaigns.show', $completedWithoutFailures))
            ->assertInertia(fn ($page) => $page->where('campaign.can_retry_failed', false));

        $this->get(route('campaigns.show', $completedWithFailures))
            ->assertInertia(fn ($page) => $page->where('campaign.can_retry_failed', true));

        $this->get(route('campaigns.show', $running))
            ->assertInertia(fn ($page) => $page->where('campaign.can_retry_failed', false));
    });

    test('a partially successful campaign show page also exposes whether it can be retried', function () {
        $partial = Campaign::factory()->create(['status' => CampaignStatus::PARTIAL]);
        CampaignRecipient::factory()->create(['campaign_id' => $partial->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $partial->id, 'status' => CampaignRecipientStatus::FAILED]);

        $this->get(route('campaigns.show', $partial))
            ->assertInertia(fn ($page) => $page->where('campaign.can_retry_failed', true));
    });

    test('the show page exposes started_at and completed_at', function () {
        $campaign = Campaign::factory()->create([
            'status' => CampaignStatus::COMPLETED,
            'started_at' => '2026-01-01 10:00:00',
            'completed_at' => '2026-01-01 10:05:00',
        ]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertInertia(fn ($page) => $page
            ->where('campaign.started_at', $campaign->started_at->toJSON())
            ->where('campaign.completed_at', $campaign->completed_at->toJSON())
        );
    });

    test('the show page recipients listing includes all statuses, paginated', function () {
        $campaign = Campaign::factory()->create();
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::FAILED]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PENDING]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertInertia(fn ($page) => $page
            ->has('recipients.data', 4)
            ->where('recipients.per_page', 15)
        );
    });

    test('the recipients listing exposes rendered_content and error_code', function () {
        $campaign = Campaign::factory()->create();
        CampaignRecipient::factory()->create([
            'campaign_id' => $campaign->id,
            'status' => CampaignRecipientStatus::FAILED,
            'error_code' => 'MESSAGE_SEND_FAILED',
            'rendered_content' => 'Olá!',
        ]);

        $response = $this->get(route('campaigns.show', $campaign));

        $response->assertInertia(fn ($page) => $page
            ->where('recipients.data.0.rendered_content', 'Olá!')
            ->where('recipients.data.0.error_code', 'MESSAGE_SEND_FAILED')
        );
    });

    test('the recipients listing search matches company name or phone', function () {
        $campaign = Campaign::factory()->create();
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'company_name' => 'Empresa Alfa', 'phone' => '5581911111111']);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'company_name' => 'Empresa Beta', 'phone' => '5581922222222']);

        $this->get(route('campaigns.show', ['campaign' => $campaign, 'search' => 'Alfa']))
            ->assertInertia(fn ($page) => $page
                ->has('recipients.data', 1)
                ->where('recipients.data.0.company_name', 'Empresa Alfa')
            );

        $this->get(route('campaigns.show', ['campaign' => $campaign, 'search' => '5581922222222']))
            ->assertInertia(fn ($page) => $page
                ->has('recipients.data', 1)
                ->where('recipients.data.0.company_name', 'Empresa Beta')
            );
    });

    test('the recipients listing status filter narrows results and folds processing into pending', function () {
        $campaign = Campaign::factory()->create();
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::FAILED]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PENDING]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::PROCESSING]);

        $this->get(route('campaigns.show', ['campaign' => $campaign, 'status' => 'sent']))
            ->assertInertia(fn ($page) => $page->has('recipients.data', 1));

        $this->get(route('campaigns.show', ['campaign' => $campaign, 'status' => 'failed']))
            ->assertInertia(fn ($page) => $page->has('recipients.data', 1));

        $this->get(route('campaigns.show', ['campaign' => $campaign, 'status' => 'pending']))
            ->assertInertia(fn ($page) => $page->has('recipients.data', 2));
    });

    test('the failedRecipients retry list still includes every failed lead regardless of the recipients page or filter', function () {
        $campaign = Campaign::factory()->create();
        CampaignRecipient::factory()->count(20)->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::SENT]);
        CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => CampaignRecipientStatus::FAILED]);

        $response = $this->get(route('campaigns.show', ['campaign' => $campaign, 'status' => 'sent']));

        $response->assertInertia(fn ($page) => $page
            ->has('recipients.data', 15)
            ->has('failedRecipients', 1)
        );
    });

    test('the create page pre-selects the leads given in the lead_ids query string', function () {
        $failedLead = Lead::factory()->create(['phone' => '5581999999999']);
        $otherLead = Lead::factory()->create(['phone' => '5581988888888']);

        $response = $this->get(route('campaigns.create', ['lead_ids' => [$failedLead->id]]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Create')
            ->where('preselectedLeadIds', [$failedLead->id])
        );

        expect($otherLead)->not->toBeNull();
    });

    test('the create page ignores lead_ids that are not selectable for campaigns', function () {
        $lead = Lead::factory()->create(['phone' => '5581999999999']);
        $otherUsersLead = Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '5581988888888']);
        $noPhoneLead = Lead::factory()->create(['phone' => null]);

        $response = $this->get(route('campaigns.create', [
            'lead_ids' => [$lead->id, $otherUsersLead->id, $noPhoneLead->id, 999999],
        ]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('campaigns/Create')
            ->where('preselectedLeadIds', [$lead->id])
        );
    });

    test('a running campaign cannot be started again', function () {
        Queue::fake();
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

        $response = $this->post(route('campaigns.start', $campaign));

        $response->assertForbidden();
        Queue::assertNotPushed(SendCampaignRecipientJob::class);
    });

    test('a completed campaign cannot be started again', function () {
        Queue::fake();
        $campaign = Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);

        $response = $this->post(route('campaigns.start', $campaign));

        $response->assertForbidden();
        Queue::assertNotPushed(SendCampaignRecipientJob::class);
    });
});

describe('the campaign screens', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('the list counts campaigns by status regardless of the filter', function () {
        Campaign::factory()->count(2)->create(['status' => CampaignStatus::DRAFT]);
        Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);

        $this->get(route('campaigns.index', ['status' => 'completed']))
            ->assertInertia(fn ($page) => $page
                ->has('campaigns.data', 1)
                ->where('statusCounts.draft', 2)
                ->where('statusCounts.completed', 1)
            );
    });

    test('the create page tells how many leads are left out', function () {
        Lead::factory()->create(['phone' => '5581999999999']);
        Lead::factory()->create(['phone' => null]);

        $this->get(route('campaigns.create'))
            ->assertInertia(fn ($page) => $page->where('excludedLeadsCount', 1));
    });

    test('a campaign can be created and started in one step', function () {
        Queue::fake();
        Http::fake([
            'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected', 'phone' => '5582999999999']),
        ]);
        $lead = Lead::factory()->create(['phone' => '5581999999999']);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Começa já',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 90,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá {nome}'],
            'start' => true,
        ]);

        $campaign = Campaign::sole();
        $response->assertRedirect(route('campaigns.show', $campaign));
        expect($campaign->status)->toBe(CampaignStatus::RUNNING);
        Queue::assertPushed(SendCampaignRecipientJob::class);
    });

    test('a blocked start keeps the new campaign as a draft', function () {
        Queue::fake();
        Http::fake([
            'pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'disconnected', 'phone' => null]),
        ]);
        $lead = Lead::factory()->create(['phone' => '5581999999999']);

        $response = $this->post(route('campaigns.store'), [
            'name' => 'Sem conexão',
            'delay_min_seconds' => 30,
            'delay_max_seconds' => 90,
            'lead_ids' => [$lead->id],
            'messages' => ['Olá {nome}'],
            'start' => true,
        ]);

        $response->assertRedirect(route('campaigns.index'));
        expect(Campaign::sole()->status)->toBe(CampaignStatus::DRAFT);
        Queue::assertNothingPushed();
    });
});
