<?php

use App\Enums\ProductType;
use App\Filament\Resources\Products\Pages\EditProduct as AdminEditProduct;
use App\Filament\Vendor\Resources\Products\Pages\EditProduct as VendorEditProduct;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    (new RolePermissionSeeder)->run();
});

/**
 * Regression coverage for a real bug: a Variable product is priced per
 * variation (see Product::displayPrice()), so letting a vendor/admin
 * change type after creation, or edit the product's own price/stock
 * fields, lets them set values the storefront silently ignores — leaving
 * the displayed price stuck at "--" with no indication why. See also
 * ProductController::update()'s required_unless-equivalent fix and the
 * mobile VendorProductFormScreen parity fix.
 */
test('a vendor cannot change a product\'s type after creation', function () {
    Filament::setCurrentPanel('vendor');
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->create(['type' => ProductType::Simple]);

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VendorEditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormFieldIsDisabled('type');
});

test('the vendor form hides price and stock fields when editing an existing variable product', function () {
    Filament::setCurrentPanel('vendor');
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->variable()->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VendorEditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormFieldIsHidden('price')
        ->assertFormFieldIsHidden('compare_at_price')
        ->assertFormFieldIsHidden('manage_stock')
        ->assertFormFieldIsHidden('stock_quantity')
        ->assertFormFieldIsHidden('stock_status')
        ->assertSee('priced per');
});

test('saving a variable product on the vendor form does not touch its price column', function () {
    Filament::setCurrentPanel('vendor');
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->variable()->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VendorEditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['short_description' => 'Comes in several sizes.'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->fresh())
        ->price->toBeNull()
        ->short_description->toBe('Comes in several sizes.');
});

function variableFormAdmin(): User
{
    $admin = User::factory()->admin()->create();
    $admin->assignRole(Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first());

    return $admin;
}

test('an admin cannot change a product\'s type after creation', function () {
    Filament::setCurrentPanel('admin');
    $admin = variableFormAdmin();
    $product = Product::factory()->create(['type' => ProductType::Simple]);

    Livewire::actingAs($admin, 'admin')
        ->test(AdminEditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormFieldIsDisabled('type');
});

test('the admin form hides price and stock fields when editing an existing variable product', function () {
    Filament::setCurrentPanel('admin');
    $admin = variableFormAdmin();
    $product = Product::factory()->variable()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(AdminEditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormFieldIsHidden('price')
        ->assertFormFieldIsHidden('compare_at_price')
        ->assertFormFieldIsHidden('manage_stock')
        ->assertFormFieldIsHidden('stock_quantity')
        ->assertFormFieldIsHidden('stock_status')
        ->assertSee('priced per');
});
