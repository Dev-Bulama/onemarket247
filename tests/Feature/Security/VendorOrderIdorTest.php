<?php

use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOrder;

test('a vendor cannot view another vendor order via the Filament vendor panel', function () {
    $owner = User::factory()->vendorOwner()->create();
    Vendor::factory()->create(['user_id' => $owner->id]);

    $otherVendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $otherVendor->id]);
    $otherOrder = VendorOrder::factory()->create(['vendor_id' => $otherVendor->id]);

    // Filament's resource query is scoped to the vendor's own orders, so a
    // cross-vendor ID isn't just forbidden — it's not found at all, which
    // is the stronger protection (it doesn't even confirm the record exists).
    $this->actingAs($owner, 'vendor')
        ->get("/vendor/vendor-orders/{$otherOrder->id}")
        ->assertNotFound();
});
