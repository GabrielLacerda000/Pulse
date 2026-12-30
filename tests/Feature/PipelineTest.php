<?php

use App\Enums\CadenceStatus;
use App\Enums\LeadStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Lead;
use App\Models\LeadCadence;
use App\Models\MessageTemplate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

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
            'X-Inertia-Partial-Data' => 'leads,totals',
        ]);

        $response->assertOk()
            ->assertJsonCount(1, 'props.leads')
            ->assertJsonPath('props.totals.new', 1)
            ->assertJsonMissingPath('props.filterOptions');

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query) => str_contains($query, 'distinct') || str_contains($query, 'message_templates')))
            ->toBeEmpty();
    });

    test('each column starts with 20 Leads and carries the total of its stage', function () {
        Lead::factory()->count(23)->create(['status' => LeadStatus::NEW]);
        Lead::factory()->count(2)->create(['status' => LeadStatus::WON]);

        $this->get(route('pipeline.index'))->assertInertia(fn (Assert $page) => $page
            ->where('leads', fn ($leads) => collect($leads)->countBy('status')->all() === ['new' => 20, 'won' => 2])
            ->where('columnSize', 20)
            ->where('totals', ['new' => 23, 'contacted' => 0, 'conversation' => 0, 'meeting' => 0, 'proposal' => 0, 'won' => 2, 'lost' => 0])
        );
    });

    test('the totals reflect the filters while each column still carries at most 20 Leads', function () {
        Lead::factory()->count(22)->create(['status' => LeadStatus::NEW, 'city' => 'Recife']);
        Lead::factory()->count(3)->create(['status' => LeadStatus::NEW, 'city' => 'Olinda']);

        $this->get(route('pipeline.index', ['city' => 'Recife']))->assertInertia(fn (Assert $page) => $page
            ->has('leads', 20)
            ->where('totals.new', 22)
        );
    });

    test('loading more brings the next Leads of that column only, none repeated or skipped', function () {
        // All moved in the same second, so only the id separates them.
        $this->freezeSecond();
        $new = Lead::factory()->count(45)->create(['status' => LeadStatus::NEW]);
        Lead::factory()->count(25)->create(['status' => LeadStatus::WON]);
        $newestFirst = $new->pluck('id')->reverse()->values();

        $idsOf = fn (array $headers, string $status): array => collect($this->get(route('pipeline.index'), $headers)->inertiaProps('leads'))
            ->where('status', $status)->pluck('id')->all();

        $more = ['X-Pipeline-Loaded' => json_encode(['new' => 40])];

        expect($idsOf([], 'new'))->toBe($newestFirst->take(20)->all())
            ->and($idsOf($more, 'new'))->toBe($newestFirst->take(40)->all())
            ->and($idsOf($more, 'won'))->toHaveCount(20);
    });

    test('a move keeps the loaded cards and updates both column totals', function () {
        $new = Lead::factory()->count(30)->create(['status' => LeadStatus::NEW]);
        Lead::factory()->count(20)->create(['status' => LeadStatus::WON]);
        $moved = $new->last();

        // What the board sends: the redirect back to it keeps the header.
        $page = $this->from(route('pipeline.index'))
            ->followingRedirects()
            ->withHeaders(['X-Pipeline-Loaded' => json_encode(['new' => 25, 'won' => 21])])
            ->patch(route('leads.status.update', $moved), ['status' => LeadStatus::WON->value]);

        $page->assertInertia(fn (Assert $page) => $page
            ->where('leads', fn ($leads) => collect($leads)->countBy('status')->all() === ['new' => 25, 'won' => 21])
            ->where('totals.new', 29)
            ->where('totals.won', 21)
        );
    });

    test('the totals do not count Leads belonging to another user', function () {
        Lead::factory()->count(2)->create(['user_id' => User::factory()->create()->id]);
        Lead::factory()->create();

        $this->get(route('pipeline.index'))->assertInertia(fn (Assert $page) => $page
            ->has('leads', 1)
            ->where('totals.new', 1)
        );
    });
});
