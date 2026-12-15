<?php

use App\Actions\MatchLeadByPhoneAction;
use App\Enums\MessageStatus;
use App\Models\Lead;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->match = app(MatchLeadByPhoneAction::class);
});

test('only the leads with the number are loaded', function () {
    $target = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    Lead::factory()->count(3)->create(['phone' => '(82) 99999-8888']);
    Lead::factory()->create(['phone' => null]);

    $loaded = [];
    Event::listen('eloquent.retrieved: '.Lead::class, function (Lead $lead) use (&$loaded): void {
        $loaded[] = $lead->id;
    });

    $found = $this->match->execute('558134827554');

    expect($found->id)->toBe($target->id)
        ->and($loaded)->toBe([$target->id]);
});

test('a number with the ninth digit finds a lead stored without it', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 8888-7777']);

    expect($this->match->execute('5581988887777')->id)->toBe($lead->id);
});

test('a number without the ninth digit finds a lead stored with it', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 98888-7777']);

    expect($this->match->execute('558188887777')->id)->toBe($lead->id);
});

test('a number no lead has finds nothing', function () {
    Lead::factory()->create(['phone' => '(81) 98888-7777']);

    expect($this->match->execute('5582999990000'))->toBeNull();
});

test('leads of other users are never found', function () {
    Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '(81) 98888-7777']);

    expect($this->match->execute('5581988887777'))->toBeNull();
});

test('among leads sharing a number the most recently messaged one wins', function () {
    $older = Lead::factory()->create(['phone' => '(81) 98888-7777']);
    $messaged = Lead::factory()->create(['phone' => '(81) 98888-7777']);
    Lead::factory()->create(['phone' => '(81) 98888-7777']);
    Message::factory()->create(['lead_id' => $messaged->id, 'status' => MessageStatus::SENT, 'sent_at' => now()]);

    expect($this->match->execute('5581988887777', $older->id)->id)->toBe($messaged->id);
});

test('with no lead ever messaged the current one is kept', function () {
    $current = Lead::factory()->create(['phone' => '(81) 98888-7777']);
    Lead::factory()->create(['phone' => '(81) 98888-7777']);

    expect($this->match->execute('5581988887777', $current->id)->id)->toBe($current->id);
});

test('with no lead messaged and no current one the newest wins', function () {
    Lead::factory()->create(['phone' => '(81) 98888-7777']);
    $newest = Lead::factory()->create(['phone' => '(81) 98888-7777']);

    expect($this->match->execute('5581988887777')->id)->toBe($newest->id);
});

test('all returns every lead sharing the number, the newest first', function () {
    $first = Lead::factory()->create(['phone' => '(81) 98888-7777']);
    $second = Lead::factory()->create(['phone' => '81988887777']);
    Lead::factory()->create(['phone' => '(82) 99999-8888']);

    expect(array_values($this->match->all('5581988887777')->modelKeys()))->toBe([$second->id, $first->id]);
});

test('the lookups behind the tie-break are indexed by lead', function () {
    expect(Schema::hasIndex('messages', ['lead_id', 'status', 'sent_at']))->toBeTrue()
        ->and(Schema::hasIndex('campaign_recipients', ['lead_id', 'status', 'updated_at']))->toBeTrue();
});
