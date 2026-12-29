<?php

use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->travelTo('2026-12-08 15:00:00');
});

/**
 * @param  list<string>  $companyNames
 */
function expectBoardOrder(array $companyNames): void
{
    test()->get(route('pipeline.index'))->assertInertia(fn (Assert $page) => $page
        ->where('leads', fn ($leads) => collect($leads)->pluck('company_name')->all() === $companyNames));
}

/**
 * @param  list<string>  $companyNames  Those of the "Contacted" column.
 */
function expectContactedCardOrder(array $companyNames): void
{
    test()->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
        ->where('pipeline.1.status', LeadStatus::CONTACTED->value)
        ->where('pipeline.1.leads', fn ($leads) => collect($leads)->pluck('company_name')->all() === $companyNames));
}

/**
 * Two contacted Leads, "Recente" having entered the column after "Antiga".
 *
 * @return array{Lead, Lead}
 */
function contactedLeads(): array
{
    $older = Lead::factory()->create(['company_name' => 'Antiga', 'phone' => '5581988887777']);
    $newer = Lead::factory()->create(['company_name' => 'Recente']);

    foreach ([$older, $newer] as $lead) {
        test()->travel(1)->hours();
        test()->patch(route('leads.status.update', $lead), ['status' => LeadStatus::CONTACTED->value]);
    }

    test()->travel(1)->hours();

    return [$older, $newer];
}

test('a Lead just moved is first in its new column', function () {
    [$older] = contactedLeads();
    expectBoardOrder(['Recente', 'Antiga']);
    expectContactedCardOrder(['Recente', 'Antiga']);

    $this->patch(route('leads.status.update', $older), ['status' => LeadStatus::NEW->value]);
    $this->travel(1)->hours();
    $this->patch(route('leads.status.update', $older), ['status' => LeadStatus::CONTACTED->value]);

    expectBoardOrder(['Antiga', 'Recente']);
    expectContactedCardOrder(['Antiga', 'Recente']);
});

test('editing notes or importing a duplicate leaves the order unchanged', function () {
    [$older] = contactedLeads();

    $this->patch(route('leads.notes.update', $older), ['notes' => 'Ligar na sexta.'])->assertSessionHasNoErrors();
    $this->post(route('leads.import.preview'), ['file' => fakeLeadsSpreadsheet([
        ['Antiga', 'Restaurante', '81988887777', '', '', 'Sim', '', 'Sim', 'Recife', 'PE', 'Novo', 'Com site', '90', '4.9', '50', 'google_maps', '', ''],
    ])])->assertOk();
    $this->post(route('leads.import.store'))->assertRedirect(route('leads.index'));

    expect($older->fresh())->notes->toBe('Ligar na sexta.')->score->toBe(90);
    expectBoardOrder(['Recente', 'Antiga']);
    expectContactedCardOrder(['Recente', 'Antiga']);
});

test('Leads that already existed are ordered by their latest recorded move, or else by their creation', function () {
    $migration = require glob(database_path('migrations/*_add_status_changed_at_to_leads_table.php'))[0];
    $migration->down();

    $lead = fn (string $name, string $createdAt): Lead => Lead::withoutEvents(fn () => Lead::factory()->create([
        'company_name' => $name,
        'status' => LeadStatus::CONTACTED,
        'user_id' => auth()->id(),
        'created_at' => $createdAt,
    ]));
    $history = fn (Lead $lead, ?LeadStatus $from, string $changedAt) => $lead->statusChanges()->create([
        'from_status' => $from,
        'to_status' => LeadStatus::CONTACTED,
        'changed_at' => $changedAt,
    ]);

    $movedTwice = $lead('Movida duas vezes', '2026-11-01 10:00:00');
    $history($movedTwice, LeadStatus::NEW, '2026-12-05 10:00:00');
    $history($movedTwice, LeadStatus::MEETING, '2026-12-03 10:00:00');
    // The history's initial entry carries the date of its own migration.
    $untouched = $lead('Nunca movida', '2026-12-04 10:00:00');
    $history($untouched, null, '2026-12-07 10:00:00');
    $movedOnce = $lead('Movida uma vez', '2026-11-02 10:00:00');
    $history($movedOnce, LeadStatus::NEW, '2026-12-02 10:00:00');

    $migration->up();

    expectBoardOrder(['Movida duas vezes', 'Nunca movida', 'Movida uma vez']);
    expectContactedCardOrder(['Movida duas vezes', 'Nunca movida', 'Movida uma vez']);
});

test('the queries of a column and of the new Leads of a period are indexed', function () {
    expect(Schema::hasIndex('leads', ['user_id', 'status', 'status_changed_at']))->toBeTrue()
        ->and(Schema::hasIndex('leads', ['user_id', 'created_at']))->toBeTrue();
});
