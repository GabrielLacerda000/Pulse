<?php

use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Models\Conversation;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\Message;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests cannot create a Lead from a Conversation', function () {
    $conversation = Conversation::factory()->create();

    $this->post(route('conversations.lead.store', $conversation), ['company_name' => 'Padaria Central'])
        ->assertRedirect(route('login'));

    $this->assertDatabaseCount('leads', 0);
});

describe('as a user', function () {
    beforeEach(function () {
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    });

    test('a Conversation carries its Lead\'s data', function () {
        $lead = Lead::factory()->create([
            'company_name' => 'Padaria Central',
            'category' => 'Padaria',
            'email' => 'contato@padaria.test',
            'city' => 'Recife',
            'status' => LeadStatus::CONTACTED,
            'notes' => 'Prefere falar à tarde',
        ]);
        $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

        $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
            ->where('conversation.lead.id', $lead->id)
            ->where('conversation.lead.company_name', 'Padaria Central')
            ->where('conversation.lead.category', 'Padaria')
            ->where('conversation.lead.email', 'contato@padaria.test')
            ->where('conversation.lead.city', 'Recife')
            ->where('conversation.lead.status', 'contacted')
            ->where('conversation.lead.notes', 'Prefere falar à tarde'));
    });

    test('a Conversation says whether its Lead has an active Cadence', function (?CadenceStatus $cadence, bool $hasActiveCadence) {
        $lead = Lead::factory()->create();
        $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

        if ($cadence !== null) {
            LeadCadence::factory()->create(['lead_id' => $lead->id, 'status' => $cadence]);
        }

        $this->get(route('conversations.show', $conversation))->assertInertia(fn (Assert $page) => $page
            ->where('conversation.lead.has_active_cadence', $hasActiveCadence));
    })->with([
        'never entered' => [null, false],
        'active' => [CadenceStatus::ACTIVE, true],
        'ended by a closing move' => [CadenceStatus::CLOSED, false],
    ]);

    test('the Lead form opens with the Conversation\'s number prefilled', function (string $phone, string $prefilled) {
        $conversation = Conversation::factory()->create(['phone' => $phone]);

        $this->get(route('conversations.lead.create', $conversation))->assertInertia(fn (Assert $page) => $page
            ->component('conversations/CreateLead')
            ->where('conversation.id', $conversation->id)
            ->where('phone', $prefilled));
    })->with([
        'Brazilian mobile' => ['5582999999999', '5582999999999'],
        'Brazilian without the ninth digit' => ['558299999999', '558299999999'],
        'foreign number keeps its country code explicit' => ['14155552671', '+14155552671'],
    ]);

    test('the new Lead is linked to the Conversation and belongs to its owner', function () {
        $conversation = Conversation::factory()->create(['phone' => '5582999999999']);

        $this->post(route('conversations.lead.store', $conversation), [
            'company_name' => 'Padaria Central',
            'phone' => '82999999999',
        ])->assertRedirect(route('conversations.show', $conversation));

        $lead = Lead::query()->sole();

        expect($lead->user_id)->toBe($this->user->id)
            ->and($lead->company_name)->toBe('Padaria Central')
            ->and($lead->phone)->toBe('82999999999')
            ->and($lead->status)->toBe(LeadStatus::NEW)
            ->and($conversation->fresh()->lead_id)->toBe($lead->id);
    });

    test('a Lead created from a Conversation the other side wrote in starts in conversation, outside the Cadence', function () {
        $conversation = Conversation::factory()->create(['phone' => '5582999999999']);
        Message::factory()->create(['conversation_id' => $conversation->id]);

        $this->post(route('conversations.lead.store', $conversation), ['company_name' => 'Padaria Central', 'phone' => '82999999999']);

        expect(Lead::query()->sole()->status)->toBe(LeadStatus::CONVERSATION)
            ->and(LeadCadence::query()->count())->toBe(0);
    });

    test('an automated greeting is not an answer', function () {
        $conversation = Conversation::factory()->create(['phone' => '5582999999999']);
        Message::factory()->create(['conversation_id' => $conversation->id, 'is_automated_greeting' => true]);

        $this->post(route('conversations.lead.store', $conversation), ['company_name' => 'Padaria Central', 'phone' => '82999999999']);

        expect(Lead::query()->sole()->status)->toBe(LeadStatus::NEW);
    });

    test('a reply later marked as an automated greeting takes the new Lead back to new', function () {
        $conversation = Conversation::factory()->create(['phone' => '5582999999999']);
        $message = Message::factory()->create(['conversation_id' => $conversation->id]);
        $this->post(route('conversations.lead.store', $conversation), ['company_name' => 'Padaria Central', 'phone' => '82999999999']);

        $this->put(route('conversations.messages.automated-greeting.update', [$conversation, $message]));

        expect(Lead::query()->sole()->status)->toBe(LeadStatus::NEW);
    });

    test('an invalid Lead leaves the Conversation without one', function () {
        $conversation = Conversation::factory()->create();

        $this->post(route('conversations.lead.store', $conversation), ['company_name' => ''])
            ->assertSessionHasErrors('company_name');

        $this->assertDatabaseCount('leads', 0);
        expect($conversation->fresh()->lead_id)->toBeNull();
    });

    test('a Conversation that already has a Lead does not get another', function () {
        $lead = Lead::factory()->create();
        $conversation = Conversation::factory()->create(['lead_id' => $lead->id]);

        $this->get(route('conversations.lead.create', $conversation))
            ->assertRedirect(route('conversations.show', $conversation));
        $this->post(route('conversations.lead.store', $conversation), ['company_name' => 'Outra'])
            ->assertRedirect(route('conversations.show', $conversation));

        $this->assertDatabaseCount('leads', 1);
        expect($conversation->fresh()->lead_id)->toBe($lead->id);
    });

    test('a number that already has a Lead links it instead of creating another', function (string $method, string $route) {
        $conversation = Conversation::factory()->create(['phone' => '558188887777']);
        $lead = Lead::factory()->create(['company_name' => 'Padaria Central', 'phone' => null]);
        // Stored before Leads were linked on save.
        Lead::query()->whereKey($lead->id)->update(['phone' => '(81) 98888-7777', 'normalized_phone' => '5581988887777']);

        $this->{$method}(route($route, $conversation), ['company_name' => 'Outra'])
            ->assertRedirect(route('conversations.show', $conversation))
            ->assertInertiaFlash('toast', ['type' => 'info', 'message' => 'Este número já é o contato Padaria Central. A conversa foi vinculada a ele.']);

        $this->assertDatabaseCount('leads', 1);
        expect($conversation->fresh()->lead_id)->toBe($lead->id);
    })->with([
        'opening the form' => ['get', 'conversations.lead.create'],
        'saving the form' => ['post', 'conversations.lead.store'],
    ]);

    test('another user\'s Conversation is not found', function () {
        $conversation = Conversation::factory()->create(['user_id' => User::factory()->create()->id]);

        $this->get(route('conversations.lead.create', $conversation))->assertNotFound();
        $this->post(route('conversations.lead.store', $conversation), ['company_name' => 'Intrusa'])->assertNotFound();

        $this->assertDatabaseCount('leads', 0);
    });
});
