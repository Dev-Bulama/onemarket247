<?php

use App\Enums\UserType;
use App\Enums\VendorStatus;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOrder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    (new RolePermissionSeeder)->run();
});

function queryCountFor(callable $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();

    return count(DB::getQueryLog());
}

test('admin orders index query count does not scale with order count (N+1 check)', function () {
    $admin = User::factory()->admin()->create();
    $admin->assignRole(Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first());

    Order::factory()->count(3)->create();
    $small = queryCountFor(fn () => $this->actingAs($admin, 'admin')->get('/admin/orders')->assertOk());

    Order::factory()->count(20)->create();
    $large = queryCountFor(fn () => $this->actingAs($admin, 'admin')->get('/admin/orders')->assertOk());

    dump("admin/orders: 3 orders = {$small} queries, 23 orders = {$large} queries");
    expect($large)->toBeLessThan($small + 5);
});

test('shop page query count does not scale with product count (N+1 check)', function () {
    $category = Category::factory()->create();
    Product::factory()->count(5)->create()->each(fn ($p) => $p->categories()->attach($category->id, ['is_primary' => true]));
    $small = queryCountFor(fn () => $this->get('/shop')->assertOk());

    Product::factory()->count(30)->create()->each(fn ($p) => $p->categories()->attach($category->id, ['is_primary' => true]));
    $large = queryCountFor(fn () => $this->get('/shop')->assertOk());

    dump("shop: 5 products = {$small} queries, 35 products = {$large} queries");
    expect($large)->toBeLessThan($small + 5);
})->skip('BUG-006: N+1 on every storefront product listing page — FiltersProducts::filteredProducts() only eager-loads brand+media, but the shared product-card partial also touches vendor->store->city and averageRating()/approvedReviews()->count() per product. Scheduled for Phase 4.');

test('vendor orders index query count does not scale with order count (N+1 check)', function () {
    $owner = User::factory()->create(['user_type' => UserType::VendorOwner]);
    $vendor = Vendor::factory()->create(['user_id' => $owner->id, 'status' => VendorStatus::Approved]);
    Store::factory()->create(['vendor_id' => $vendor->id]);

    VendorOrder::factory()->count(3)->create(['vendor_id' => $vendor->id]);
    $small = queryCountFor(fn () => $this->actingAs($owner, 'vendor')->get('/vendor/vendor-orders')->assertOk());

    VendorOrder::factory()->count(20)->create(['vendor_id' => $vendor->id]);
    $large = queryCountFor(fn () => $this->actingAs($owner, 'vendor')->get('/vendor/vendor-orders')->assertOk());

    dump("vendor/vendor-orders: 3 orders = {$small} queries, 23 orders = {$large} queries");
    expect($large)->toBeLessThan($small + 5);
});
