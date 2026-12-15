<?php

use App\Actions\ImportLeadsAction;
use App\Enums\LeadImportRowStatus;
use App\Models\Lead;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('creating a lead stores its phone in the normalized form', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 3482-7554']);

    expect($lead->fresh()->normalized_phone)->toBe('558134827554');
});

test('a phone that cannot be normalized leaves the normalized phone empty', function () {
    $lead = Lead::factory()->create(['phone' => '123']);

    expect($lead->fresh()->normalized_phone)->toBeNull();
});

test('editing the phone updates the normalized phone', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 3482-7554']);

    $lead->update(['phone' => '(82) 99999-8888']);

    expect($lead->fresh()->normalized_phone)->toBe('5582999998888');
});

test('clearing the phone clears the normalized phone', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 3482-7554']);

    $lead->update(['phone' => null]);

    expect($lead->fresh()->normalized_phone)->toBeNull();
});

test('importing a new lead stores its normalized phone', function () {
    (new ImportLeadsAction)->execute([[
        'status' => LeadImportRowStatus::NEW->value,
        'attributes' => ['company_name' => 'Clínica Sorriso', 'phone' => '(81) 3482-7554'],
    ]]);

    expect(Lead::query()->firstOrFail()->normalized_phone)->toBe('558134827554');
});

test('re-importing a duplicate keeps the normalized phone', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 3482-7554']);

    (new ImportLeadsAction)->execute([[
        'status' => LeadImportRowStatus::DUPLICATE->value,
        'lead_id' => $lead->id,
        'attributes' => ['company_name' => 'Clínica Sorriso', 'phone' => '(81) 3482-7554', 'score' => 90],
    ]]);

    expect($lead->fresh())
        ->score->toBe(90)
        ->normalized_phone->toBe('558134827554');
});

test('the backfill migration fills the normalized phone of existing leads', function () {
    $withPhone = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    $withoutPhone = Lead::factory()->create(['phone' => null]);
    $invalid = Lead::factory()->create(['phone' => '123']);
    Lead::withoutGlobalScopes()->update(['normalized_phone' => null]);

    $migration = require database_path('migrations/2026_12_15_172607_backfill_leads_normalized_phone.php');
    $migration->up();

    expect($withPhone->fresh()->normalized_phone)->toBe('558134827554')
        ->and($withoutPhone->fresh()->normalized_phone)->toBeNull()
        ->and($invalid->fresh()->normalized_phone)->toBeNull();
});

test('the backfill migration reaches the leads of every user', function () {
    $lead = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    $other = User::factory()->create();
    $otherLead = Lead::factory()->create(['user_id' => $other->id, 'phone' => '(82) 99999-8888']);
    Lead::withoutGlobalScopes()->update(['normalized_phone' => null]);

    $migration = require database_path('migrations/2026_12_15_172607_backfill_leads_normalized_phone.php');
    $migration->up();

    expect($otherLead->fresh()->normalized_phone)->toBe('5582999998888');
});
