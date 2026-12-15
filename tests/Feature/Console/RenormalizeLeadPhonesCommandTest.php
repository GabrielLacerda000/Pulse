<?php

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

const STALE_NORMALIZED_PHONE = '5500000000000';
const LANDLINE_NORMALIZED_PHONE = '558134827554';

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('leads:renormalize-phones refreshes the normalized phone of stale leads', function () {
    $stale = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    DB::table('leads')->where('id', $stale->id)->update(['normalized_phone' => STALE_NORMALIZED_PHONE]);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    expect($stale->fresh()->normalized_phone)->toBe(LANDLINE_NORMALIZED_PHONE);
});

test('leads:renormalize-phones reaches the leads of every user', function () {
    $other = Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '(82) 99999-8888']);
    DB::table('leads')->update(['normalized_phone' => null]);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    expect($other->fresh()->normalized_phone)->toBe('5582999998888');
});

test('leads:renormalize-phones clears the normalized phone of a lead whose phone no longer normalizes', function () {
    $lead = Lead::factory()->create(['phone' => '123']);
    DB::table('leads')->where('id', $lead->id)->update(['normalized_phone' => LANDLINE_NORMALIZED_PHONE]);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    expect($lead->fresh()->normalized_phone)->toBeNull();
});

test('leads:renormalize-phones reports a single lead in the singular', function () {
    $stale = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    Lead::factory()->create(['phone' => '(82) 99999-8888']);
    DB::table('leads')->where('id', $stale->id)->update(['normalized_phone' => null]);

    $this->artisan('leads:renormalize-phones')
        ->expectsOutputToContain('1 lead updated')
        ->assertSuccessful();
});

test('leads:renormalize-phones reports several leads in the plural', function () {
    Lead::factory()->count(2)->create(['phone' => '(81) 3482-7554']);
    DB::table('leads')->update(['normalized_phone' => STALE_NORMALIZED_PHONE]);

    $this->artisan('leads:renormalize-phones')
        ->expectsOutputToContain('2 leads updated')
        ->assertSuccessful();
});

test('running leads:renormalize-phones again changes nothing', function () {
    Lead::factory()->create(['phone' => '(81) 3482-7554']);
    DB::table('leads')->update(['normalized_phone' => STALE_NORMALIZED_PHONE]);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    $this->artisan('leads:renormalize-phones')
        ->expectsOutputToContain('0 leads updated')
        ->assertSuccessful();
});
