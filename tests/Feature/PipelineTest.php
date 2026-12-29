<?php

use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('pipeline.index'));

    $response->assertRedirect(route('login'));
});

describe('as an authenticated user', function () {
    beforeEach(function () {
        $this->actingAs(User::factory()->create());
    });

    test('pipeline index lists all leads', function () {
        Lead::factory()->count(3)->create();

        $response = $this->get(route('pipeline.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('pipeline/Index')
            ->has('leads', 3)
        );
    });

    test('pipeline index does not carry rendered message templates', function () {
        Lead::factory()->create();
        MessageTemplate::factory()->create();

        $response = $this->get(route('pipeline.index'));

        $response->assertInertia(fn ($page) => $page
            ->missing('leads.0.message_templates')
        );
    });

    test('the board says which leads have an active Cadence', function (?CadenceStatus $cadence, bool $hasActiveCadence) {
        $lead = Lead::factory()->create();

        if ($cadence !== null) {
            LeadCadence::factory()->create(['lead_id' => $lead->id, 'status' => $cadence]);
        }

        $this->get(route('pipeline.index'))->assertInertia(fn ($page) => $page
            ->where('leads.0.has_active_cadence', $hasActiveCadence)
        );
    })->with([
        'never entered' => [null, false],
        'active' => [CadenceStatus::ACTIVE, true],
        'left after a reply' => [CadenceStatus::REPLIED, false],
    ]);

    test('moving a lead card between columns updates its status', function () {
        $lead = Lead::factory()->create(['status' => LeadStatus::NEW]);

        $response = $this->patch(route('leads.status.update', $lead), [
            'status' => LeadStatus::PROPOSAL->value,
        ]);

        $response->assertRedirect();
        expect($lead->fresh()->status)->toBe(LeadStatus::PROPOSAL);
    });

    test('pipeline index can be searched by company name', function () {
        Lead::factory()->create(['company_name' => 'Clínica Sorriso']);
        Lead::factory()->create(['company_name' => 'Restaurante Sabor']);

        $response = $this->get(route('pipeline.index', ['search' => 'Sorriso']));

        $response->assertInertia(fn ($page) => $page
            ->has('leads', 1)
            ->where('leads.0.company_name', 'Clínica Sorriso')
        );
    });

    test('pipeline index can be filtered by phone regardless of formatting', function () {
        Lead::factory()->create(['company_name' => 'Clínica Sorriso', 'phone' => '(81) 99999-1234']);
        Lead::factory()->create(['company_name' => 'Restaurante Sabor', 'phone' => '5511988887777']);

        $response = $this->get(route('pipeline.index', ['phone' => '999991234']));

        $response->assertInertia(fn ($page) => $page
            ->has('leads', 1)
            ->where('leads.0.company_name', 'Clínica Sorriso')
        );
    });

    test('pipeline index can be filtered by status', function () {
        Lead::factory()->create(['status' => LeadStatus::NEW]);
        Lead::factory()->create(['status' => LeadStatus::WON]);

        $response = $this->get(route('pipeline.index', ['status' => LeadStatus::WON->value]));

        $response->assertInertia(fn ($page) => $page
            ->has('leads', 1)
            ->where('leads.0.status', LeadStatus::WON->value)
        );
    });

    test('pipeline index can be filtered by category', function () {
        Lead::factory()->create(['category' => 'Restaurante']);
        Lead::factory()->create(['category' => 'Advocacia']);

        $response = $this->get(route('pipeline.index', ['category' => 'Advocacia']));

        $response->assertInertia(fn ($page) => $page
            ->has('leads', 1)
            ->where('leads.0.category', 'Advocacia')
        );
    });

    test('pipeline index can be filtered by city', function () {
        Lead::factory()->create(['city' => 'Recife']);
        Lead::factory()->create(['city' => 'Olinda']);

        $response = $this->get(route('pipeline.index', ['city' => 'Olinda']));

        $response->assertInertia(fn ($page) => $page
            ->has('leads', 1)
            ->where('leads.0.city', 'Olinda')
        );
    });

    test('pipeline index does not list leads belonging to another user', function () {
        Lead::factory()->count(2)->create(['user_id' => User::factory()->create()->id]);
        Lead::factory()->create();

        $response = $this->get(route('pipeline.index'));

        $response->assertInertia(fn ($page) => $page->has('leads', 1));
    });

    test('reloading only the leads after a move or a filter does not evaluate the templates or the filter options', function () {
        Lead::factory()->create(['city' => 'Recife']);

        DB::enableQueryLog();

        $response = $this->get(route('pipeline.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'pipeline/Index',
            'X-Inertia-Partial-Data' => 'leads',
        ]);

        $response->assertOk()
            ->assertJsonCount(1, 'props.leads')
            ->assertJsonMissingPath('props.filterOptions');

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'distinct') || str_contains($query, 'message_templates')))
            ->toBeEmpty();
    });
});
