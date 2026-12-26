<?php

use App\Enums\StoreStatus;
use App\Models\Store;
use App\Models\Vendor;

test('an active store is publicly visible by slug', function () {
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->for($vendor)->create(['name' => 'Acme Supplies', 'status' => StoreStatus::Active]);

    $this->get('/stores/'.$store->slug)
        ->assertOk()
        ->assertSee('Acme Supplies');
});

test('a store on vacation is still publicly visible with its vacation message', function () {
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->for($vendor)->create([
        'status' => StoreStatus::Vacation,
        'vacation_message' => 'Back in two weeks!',
    ]);

    $this->get('/stores/'.$store->slug)
        ->assertOk()
        ->assertSee('Back in two weeks!');
});

test('an inactive store is not publicly reachable', function () {
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->for($vendor)->create(['status' => StoreStatus::Inactive]);

    $this->get('/stores/'.$store->slug)->assertNotFound();
});

test('an unknown store slug 404s', function () {
    $this->get('/stores/does-not-exist')->assertNotFound();
});

test('the homepage does not load Tailwind from the CDN script', function () {
    // The CDN script (https://cdn.tailwindcss.com) is explicitly unsupported
    // for production by Tailwind's own docs: no purging, ships the full JIT
    // compiler to the browser. Storefront layouts must use the project's own
    // compiled Vite/Tailwind4 build instead (audit/04-BUGS.md BUG-003).
    $this->get('/')
        ->assertOk()
        ->assertDontSee('cdn.tailwindcss.com', false);
});
