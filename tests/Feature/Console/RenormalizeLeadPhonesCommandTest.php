<?php

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('leads:renormalize-phones refreshes the normalized phone of stale leads', function () {
    $this->actingAs(User::factory()->create());
    $stale = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    DB::table('leads')->where('id', $stale->id)->update(['normalized_phone' => '5500000000000']);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    expect($stale->fresh()->normalized_phone)->toBe('558134827554');
});

test('leads:renormalize-phones reaches the leads of every user', function () {
    $this->actingAs(User::factory()->create());
    $other = Lead::factory()->create(['user_id' => User::factory()->create()->id, 'phone' => '(82) 99999-8888']);
    DB::table('leads')->update(['normalized_phone' => null]);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    expect($other->fresh()->normalized_phone)->toBe('5582999998888');
});

test('leads:renormalize-phones clears the normalized phone of a lead whose phone no longer normalizes', function () {
    $this->actingAs(User::factory()->create());
    $lead = Lead::factory()->create(['phone' => '123']);
    DB::table('leads')->where('id', $lead->id)->update(['normalized_phone' => '558134827554']);

    $this->artisan('leads:renormalize-phones')->assertSuccessful();

    expect($lead->fresh()->normalized_phone)->toBeNull();
});

test('leads:renormalize-phones reports how many leads it changed', function () {
    $this->actingAs(User::factory()->create());
    $stale = Lead::factory()->create(['phone' => '(81) 3482-7554']);
    Lead::factory()->create(['phone' => '(82) 99999-8888']);
    DB::table('leads')->where('id', $stale->id)->update(['normalized_phone' => null]);

    $this->artisan('leads:renormalize-phones')
        ->expectsOutputToContain('1 lead')
        ->assertSuccessful();
});
