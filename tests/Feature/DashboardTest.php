<?php

use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\FollowUpBatchStatus;
use App\Enums\FollowUpStatus;
use App\Enums\LeadStatus;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\PulseWppErrorCode;
use App\Models\CadenceStep;
use App\Models\Campaign;
use App\Models\CampaignRecipient;
use App\Models\Conversation;
use App\Models\FollowUp;
use App\Models\FollowUpBatch;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\Suggestion;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

describe('things that need action', function () {
    // 2026-12-07 is a Monday.
    beforeEach(function () {
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);

        CadenceStep::factory()->create(['user_id' => $this->owner->id, 'day' => 3, 'content' => 'Dia 3, {nome}']);

        $this->travelTo('2026-12-07 15:00:00');
    });

    /**
     * @param  array<string, mixed>  $cadence
     */
    function leadInCadence(string $companyName, array $cadence = []): Lead
    {
        $lead = Lead::factory()->create(['company_name' => $companyName, 'phone' => '(82) 99999-8888', 'status' => 'contacted']);

        LeadCadence::factory()->create(['lead_id' => $lead->id, 'next_follow_up_on' => '2026-12-07', ...$cadence]);

        return $lead;
    }

    test("shows today's and overdue Follow-ups, the oldest first", function () {
        leadInCadence('De Hoje');
        leadInCadence('Atrasado', ['next_follow_up_on' => '2026-12-04']);
        leadInCadence('De Amanhã', ['next_follow_up_on' => '2026-12-08']);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('followUps', 2)
            ->where('followUps.0.company_name', 'Atrasado')
            ->where('followUps.0.is_overdue', true)
            ->where('followUps.1.company_name', 'De Hoje')
            ->where('followUps.1.is_overdue', false));
    });

    /**
     * @param  array<string, mixed>  $attributes
     */
    function attemptedFollowUp(Lead $lead, FollowUpStatus $status, array $attributes = []): FollowUp
    {
        return FollowUp::factory()->create([
            'lead_id' => $lead->id,
            'company_name' => $lead->company_name,
            'follow_up_batch_id' => FollowUpBatch::factory()->state(['status' => FollowUpBatchStatus::COMPLETED]),
            'status' => $status,
            ...$attributes,
        ]);
    }

    test('shows the Follow-ups that failed and are still to be sent', function () {
        $lead = leadInCadence('Padaria Sol');
        attemptedFollowUp($lead, FollowUpStatus::FAILED, ['error_code' => PulseWppErrorCode::MESSAGE_SEND_FAILED]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->has('failedFollowUps', 1)
            ->where('failedFollowUps.0.lead_id', $lead->id)
            ->where('failedFollowUps.0.company_name', 'Padaria Sol')
            ->where('failedFollowUps.0.step_number', 1)
            ->where('failedFollowUps.0.error_code', 'MESSAGE_SEND_FAILED'));
    });

    test('shows only the latest failure of a Lead, even if a later batch skipped it', function () {
        $lead = leadInCadence('Padaria Sol');
        attemptedFollowUp($lead, FollowUpStatus::FAILED, ['error_code' => PulseWppErrorCode::MESSAGE_SEND_FAILED]);
        attemptedFollowUp($lead, FollowUpStatus::FAILED, ['error_code' => PulseWppErrorCode::WHATSAPP_NOT_CONNECTED]);
        attemptedFollowUp($lead, FollowUpStatus::SKIPPED);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->has('failedFollowUps', 1)
            ->where('failedFollowUps.0.error_code', 'WHATSAPP_NOT_CONNECTED'));
    });

    test('hides failures that were resolved', function (Closure $resolve) {
        $lead = leadInCadence('Padaria Sol');
        attemptedFollowUp($lead, FollowUpStatus::FAILED);

        $resolve($lead);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('failedFollowUps', 0));
    })->with([
        'sent later' => [function (Lead $lead): void {
            attemptedFollowUp($lead, FollowUpStatus::SENT);
            LeadCadence::query()->where('lead_id', $lead->id)->update(['steps_sent' => 1]);
        }],
        'being retried' => [fn (Lead $lead) => attemptedFollowUp($lead, FollowUpStatus::PENDING)],
        'the Lead replied' => [fn (Lead $lead) => LeadCadence::query()->where('lead_id', $lead->id)->update(['status' => CadenceStatus::REPLIED])],
        'the Lead was deleted' => [fn (Lead $lead) => $lead->delete()],
    ]);

    /**
     * @param  array<int, array{0: MessageDirection, 1: string, 2?: MessageStatus}>  $messages
     */
    function conversationWith(string $companyName, array $messages, LeadStatus $status = LeadStatus::CONVERSATION): Conversation
    {
        $lead = Lead::factory()->create(['company_name' => $companyName, 'status' => $status]);
        $conversation = Conversation::factory()->create([
            'lead_id' => $lead->id,
            'last_message_at' => collect($messages)->max(fn (array $message): string => $message[1]),
        ]);

        foreach ($messages as $message) {
            Message::factory()->create([
                'conversation_id' => $conversation->id,
                'direction' => $message[0],
                'sent_at' => $message[1],
                'status' => $message[2] ?? MessageStatus::SENT,
            ]);
        }

        return $conversation;
    }

    test('shows Conversations stalled for 3 days after the Lead replied, the longest first', function () {
        conversationWith('Parada há 3 dias', [[MessageDirection::INBOUND, '2026-12-04 15:00:00']]);
        conversationWith('Parada há mais tempo', [
            [MessageDirection::INBOUND, '2026-11-28 10:00:00'],
            [MessageDirection::OUTBOUND, '2026-12-01 10:00:00'],
        ]);
        conversationWith('Ainda recente', [[MessageDirection::INBOUND, '2026-12-04 15:00:01']]);
        conversationWith('Respondida ontem', [
            [MessageDirection::INBOUND, '2026-11-28 10:00:00'],
            [MessageDirection::OUTBOUND, '2026-12-06 10:00:00'],
        ]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('stalledAfterDays', 3)
            ->has('stalledConversations.data', 2)
            ->where('stalledConversations.data.0.lead.company_name', 'Parada há mais tempo')
            ->where('stalledConversations.data.0.latest_message.direction', 'outbound')
            ->where('stalledConversations.data.1.lead.company_name', 'Parada há 3 dias'));
    });

    test('a send that failed does not count as activity', function () {
        conversationWith('Padaria Sol', [
            [MessageDirection::INBOUND, '2026-12-01 10:00:00'],
            [MessageDirection::OUTBOUND, '2026-12-07 10:00:00', MessageStatus::FAILED],
        ]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('stalledConversations.data', 1));
    });

    test('does not call a Conversation stalled', function (array $messages, LeadStatus $status) {
        conversationWith('Padaria Sol', $messages, $status);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('stalledConversations.data', 0));
    })->with([
        'when the Lead never replied' => [[[MessageDirection::OUTBOUND, '2026-12-01 10:00:00']], LeadStatus::CONTACTED],
        'when the Lead was won' => [[[MessageDirection::INBOUND, '2026-12-01 10:00:00']], LeadStatus::WON],
        'when the Lead was lost' => [[[MessageDirection::INBOUND, '2026-12-01 10:00:00']], LeadStatus::LOST],
    ]);

    test('does not call a Conversation without a Lead stalled', function () {
        $conversation = Conversation::factory()->create(['last_message_at' => '2026-12-01 10:00:00']);
        Message::factory()->create(['conversation_id' => $conversation->id, 'sent_at' => '2026-12-01 10:00:00']);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->has('stalledConversations.data', 0));
    });

    test('shows no send in progress when nothing is running', function () {
        Campaign::factory()->create(['status' => CampaignStatus::COMPLETED]);
        FollowUpBatch::factory()->create(['status' => FollowUpBatchStatus::COMPLETED]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->where('runningSend', null));
    });

    test('shows the progress of a running Campaign', function () {
        $campaign = Campaign::factory()->create(['name' => 'Black Friday', 'status' => CampaignStatus::RUNNING]);

        foreach ([CampaignRecipientStatus::SENT, CampaignRecipientStatus::FAILED, CampaignRecipientStatus::PENDING] as $status) {
            CampaignRecipient::factory()->create(['campaign_id' => $campaign->id, 'status' => $status]);
        }

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('runningSend', [
                'type' => 'campaign',
                'campaign_id' => $campaign->id,
                'campaign_name' => 'Black Friday',
                'sent' => 1,
                'failed' => 1,
                'pending' => 1,
                'total' => 3,
                'unconfirmed' => 0,
            ]));
    });

    test('shows the progress of a running Follow-up batch', function () {
        $batch = FollowUpBatch::factory()->create();

        foreach ([FollowUpStatus::SENT, FollowUpStatus::PROCESSING, FollowUpStatus::PENDING] as $status) {
            FollowUp::factory()->create(['follow_up_batch_id' => $batch->id, 'status' => $status]);
        }

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('runningSend.type', 'follow_up_batch')
            ->where('runningSend.campaign_id', null)
            ->where('runningSend.sent', 1)
            ->where('runningSend.pending', 2)
            ->where('runningSend.total', 3));
    });

    test('shows the WhatsApp connection status once loaded', function () {
        Http::fake(['pulse-wpp.test/whatsapp/status' => Http::response(['status' => 'connected', 'phone' => '5582999998888'])]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->missing('whatsapp')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('whatsapp.status', 'connected')
                ->where('whatsapp.phone', '5582999998888')));
    });

    test('shows the WhatsApp status as unknown when the gateway is unreachable', function () {
        Http::fake(['pulse-wpp.test/*' => Http::failedConnection()]);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('whatsapp', null)));
    });

    test("shows nothing of another User's", function () {
        $lead = leadInCadence('Padaria Sol');
        attemptedFollowUp($lead, FollowUpStatus::FAILED);
        conversationWith('Mercado Lua', [[MessageDirection::INBOUND, '2026-12-01 10:00:00']]);
        Campaign::factory()->create(['status' => CampaignStatus::RUNNING]);

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('followUps', 0)
                ->has('failedFollowUps', 0)
                ->has('stalledConversations.data', 0)
                ->where('runningSend', null));
    });
});

describe('long pending lists', function () {
    beforeEach(function () {
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->travelTo('2026-12-07 15:00:00');
    });

    /**
     * Twelve pending items, the one at position 1 having waited the longest.
     *
     * @return array<int, int> their ids by position
     */
    function twelveWaiting(string $list): array
    {
        return collect(range(1, 12))->mapWithKeys(function (int $position) use ($list): array {
            $since = now()->subDays(30)->addHours($position);

            $item = match ($list) {
                'attentionRequests' => Conversation::factory()->create([
                    'attention_requested_at' => $since,
                    'attention_reason' => 'Pediu uma pessoa',
                ]),
                'suggestions' => Suggestion::factory()->create(['created_at' => $since]),
                'stalledConversations' => conversationWith("Parada {$position}", [[MessageDirection::INBOUND, $since->toDateTimeString()]]),
            };

            return [$position => $item->id];
        })->all();
    }

    dataset('pending lists', [
        'Attention requests' => ['attentionRequests', 'attention_page'],
        'suggestions' => ['suggestions', 'suggestions_page'],
        'stalled Conversations' => ['stalledConversations', 'stalled_page'],
    ]);

    test('shows the first 10 and counts them all', function (string $list) {
        $ids = twelveWaiting($list);

        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->has("{$list}.data", 10)
            ->where("{$list}.data.0.id", $ids[1])
            ->where("{$list}.data.9.id", $ids[10])
            ->where("{$list}.total", 12)
            ->where("{$list}.current_page", 1)
            ->where("{$list}.last_page", 2));
    })->with('pending lists');

    test('shows the rest on the page asked for', function (string $list, string $pageName) {
        $ids = twelveWaiting($list);

        $this->get(route('dashboard', [$pageName => 2]))->assertInertia(fn (Assert $page) => $page
            ->has("{$list}.data", 2)
            ->where("{$list}.data.0.id", $ids[11])
            ->where("{$list}.current_page", 2)
            ->where("{$list}.total", 12));
    })->with('pending lists');

    test('falls back to the last page when the one asked for has emptied', function (string $list, string $pageName) {
        $ids = twelveWaiting($list);

        $this->get(route('dashboard', [$pageName => 5]))->assertInertia(fn (Assert $page) => $page
            ->has("{$list}.data", 2)
            ->where("{$list}.data.0.id", $ids[11])
            ->where("{$list}.current_page", 2));
    })->with('pending lists');

    test('turning one list leaves the others on their page', function () {
        twelveWaiting('attentionRequests');
        twelveWaiting('suggestions');

        $this->get(route('dashboard', ['attention_page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->where('attentionRequests.current_page', 2)
            ->where('suggestions.current_page', 1));
    });

    test('a refresh keeps the page the User is on', function () {
        $ids = twelveWaiting('suggestions');

        $this->get(route('dashboard', ['suggestions_page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->reloadOnly('suggestions', fn (Assert $reload) => $reload
                ->where('suggestions.current_page', 2)
                ->where('suggestions.data.0.id', $ids[11])));
    });
});
