<?php

use App\Models\Address;
use App\Models\Country;
use App\Models\User;

/**
 * BUG-005: both Account\AddressController::update() and
 * Api\V1\AddressController::update() skip the authorization check their
 * own edit()/destroy() siblings have, letting any authenticated customer
 * overwrite another customer's saved address by ID.
 */
test('a customer cannot overwrite another customer address via the web account controller', function () {
    $victim = User::factory()->create();
    $attacker = User::factory()->create();
    $country = Country::factory()->create();

    $victimAddress = Address::factory()->create([
        'addressable_type' => User::class,
        'addressable_id' => $victim->id,
        'country_id' => $country->id,
        'full_name' => 'Victim Name',
    ]);

    $this->actingAs($attacker)->put("/account/addresses/{$victimAddress->id}", [
        'label' => 'Home',
        'full_name' => 'Attacker Overwrote This',
        'phone' => '+10000000000',
        'country_id' => $country->id,
        'address_line_1' => 'Hacked street 1',
        'postal_code' => '00000',
    ]);

    expect($victimAddress->fresh()->full_name)->toBe('Victim Name');
});

test('a customer cannot overwrite another customer address via the mobile API', function () {
    $victim = User::factory()->create();
    $attacker = User::factory()->create();
    $country = Country::factory()->create();

    $victimAddress = Address::factory()->create([
        'addressable_type' => User::class,
        'addressable_id' => $victim->id,
        'country_id' => $country->id,
        'full_name' => 'Victim Name',
    ]);

    $this->actingAs($attacker, 'sanctum')->putJson("/api/v1/addresses/{$victimAddress->id}", [
        'label' => 'Home',
        'full_name' => 'Attacker Overwrote This',
        'phone' => '+10000000000',
        'country_id' => $country->id,
        'address_line_1' => 'Hacked street 1',
        'postal_code' => '00000',
    ]);

    expect($victimAddress->fresh()->full_name)->toBe('Victim Name');
});
