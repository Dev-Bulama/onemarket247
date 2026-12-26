<?php

use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorWallet;

/**
 * BUG-007: a brand-new vendor's very first visit to the earnings page (web
 * or mobile) crashed with "Argument #1 ($minorAmount) must be of type int,
 * null given" — VendorWallet::firstOrCreate(['vendor_id' => ...]) inserts a
 * new row relying on the migration's column defaults (0), but Eloquent
 * never re-fetches after an insert, so the in-memory model's balance
 * columns stayed unset even though the database row itself was correct.
 */
test('a brand-new vendor with no wallet row can load the earnings page', function () {
    $owner = User::factory()->vendorOwner()->create();
    $vendor = Vendor::factory()->create(['user_id' => $owner->id]);
    Store::factory()->create(['vendor_id' => $vendor->id]);

    expect(VendorWallet::where('vendor_id', $vendor->id)->exists())->toBeFalse();

    $this->actingAs($owner, 'vendor')->get('/vendor/earnings')->assertOk();
});

test('a brand-new vendor with no wallet row can load the earnings summary via the mobile API', function () {
    $owner = User::factory()->vendorOwner()->create();
    $vendor = Vendor::factory()->create(['user_id' => $owner->id]);
    Store::factory()->create(['vendor_id' => $vendor->id]);

    $this->actingAs($owner, 'sanctum')->getJson('/api/v1/vendor/earnings')
        ->assertOk()
        ->assertJsonPath('data.pending_balance.amount', 0)
        ->assertJsonPath('data.withdrawn_balance.amount', 0);
});
