<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemCommission;
use App\Models\OrderItemTaxSnapshot;
use App\Models\PackingSlip;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\VendorOrder;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

test('seeds 25 categories with icons, 25 brands, and 25 products with images', function () {
    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);

    expect(Product::where('sku', 'like', 'DEMO-%')->count())->toBe(25)
        ->and(Category::whereIn('name', array_keys(DemoCatalogSeeder::CATEGORIES))->count())->toBe(25)
        ->and(Brand::whereIn('name', DemoCatalogSeeder::BRANDS)->count())->toBe(25);

    $category = Category::whereIn('name', array_keys(DemoCatalogSeeder::CATEGORIES))->first();
    expect($category->icon)->not->toBeNull();

    $product = Product::where('sku', 'like', 'DEMO-%')->first();
    expect($product->getFirstMediaUrl('images'))->not->toBe('');
});

test('every demo product has real warehouse stock backing its stock_quantity, so it can actually be checked out', function () {
    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);

    Product::where('sku', 'like', 'DEMO-%')->get()->each(function (Product $product) {
        $stock = $product->warehouseStocks()->first();

        expect($stock)->not->toBeNull()
            ->and($stock->on_hand)->toBe($product->stock_quantity)
            ->and($stock->warehouse->vendor_id)->toBe($product->vendor_id);
    });
});

test('the product thumbnail conversion never touches the queue, so a down queue backend cannot crash the seeder', function () {
    Queue::fake();

    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);

    Queue::assertNothingPushed();
});

test('demo-catalog:reset clears the seeded data so the seeder can run again without unique constraint errors', function () {
    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);

    Artisan::call('demo-catalog:reset', ['--force' => true]);

    expect(Product::where('sku', 'like', 'DEMO-%')->count())->toBe(0)
        ->and(Category::whereIn('name', array_keys(DemoCatalogSeeder::CATEGORIES))->count())->toBe(0);

    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);

    expect(Product::where('sku', 'like', 'DEMO-%')->count())->toBe(25);
});

/**
 * Reproduces a production failure: a demo product that was actually bought
 * (so its order item has a commission + tax snapshot row, both
 * restrictOnDelete on order_item_id) made demo-catalog:reset blow up with an
 * SQLSTATE 23000 integrity-constraint error and roll back the whole
 * transaction, leaving the demo catalog untouched.
 */
test('demo-catalog:reset clears a demo order item even when it has a commission and tax snapshot', function () {
    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);
    $product = Product::where('sku', 'like', 'DEMO-%')->first();

    $item = OrderItem::factory()->create(['product_id' => $product->id]);
    OrderItemCommission::factory()->create(['order_item_id' => $item->id]);
    OrderItemTaxSnapshot::factory()->create(['order_item_id' => $item->id]);

    Artisan::call('demo-catalog:reset', ['--force' => true]);

    expect(Product::where('sku', 'like', 'DEMO-%')->count())->toBe(0)
        ->and(OrderItem::whereKey($item->id)->exists())->toBeFalse()
        ->and(OrderItemCommission::where('order_item_id', $item->id)->exists())->toBeFalse()
        ->and(OrderItemTaxSnapshot::where('order_item_id', $item->id)->exists())->toBeFalse();
});

/**
 * A fuller reproduction of the same class of bug: once a demo order actually
 * reaches fulfilment it also has a packing slip and a shipment
 * (restrictOnDelete on vendor_order_id), and the order itself has an invoice
 * and a payment (restrictOnDelete on order_id) — every one of these blocked
 * demo-catalog:reset in production, one FK error at a time, because the
 * vendor order / order were deleted before their own children.
 */
test('demo-catalog:reset clears a fully fulfilled demo order (packing slip, shipment, invoice, payment)', function () {
    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);
    $product = Product::where('sku', 'like', 'DEMO-%')->first();

    $item = OrderItem::factory()->create(['product_id' => $product->id]);
    $vendorOrder = $item->vendorOrder;
    $order = $vendorOrder->order;

    PackingSlip::factory()->create(['vendor_order_id' => $vendorOrder->id]);
    Shipment::factory()->create(['vendor_order_id' => $vendorOrder->id]);
    Invoice::factory()->create(['order_id' => $order->id]);
    Payment::factory()->create(['order_id' => $order->id]);

    Artisan::call('demo-catalog:reset', ['--force' => true]);

    expect(Product::where('sku', 'like', 'DEMO-%')->count())->toBe(0)
        ->and(OrderItem::whereKey($item->id)->exists())->toBeFalse()
        ->and(VendorOrder::withoutGlobalScopes()->whereKey($vendorOrder->id)->exists())->toBeFalse()
        ->and(Order::whereKey($order->id)->exists())->toBeFalse();
});

/**
 * Reproduces the production incident: a demo store ("Prime Trading Co.")
 * was left behind by a vendor deletion that bypassed Eloquent entirely (the
 * same class of raw-delete bug vendors:repair-orphaned-accounts exists
 * for), so no User row with a matching demo email existed any more.
 * demo-catalog:reset's old cleanup only ever found a demo vendor/store by
 * walking user->vendor->store from a `...@onemarket247-demo.test` email,
 * so this store — unreachable that way — survived every reset and
 * collided on its unique slug the next time DemoCatalogSeeder tried to
 * recreate it. The real raw-delete mechanism isn't reproducible under this
 * suite's enforced sqlite FK checks (see VendorOnboardingTest's note on the
 * same limitation), so this asserts the actual fix directly: the store and
 * vendor are now matched and removed by their known seeded name, with no
 * dependency on a matching User row existing at all.
 */
test('demo-catalog:reset removes a demo store/vendor by name even with no matching demo-domain user left to reach it through', function () {
    $vendor = Vendor::factory()->create(['business_name' => 'Prime Trading Co.']);
    Store::factory()->create(['vendor_id' => $vendor->id, 'name' => 'Prime Trading Co.', 'slug' => 'prime-trading-co']);

    Artisan::call('demo-catalog:reset', ['--force' => true]);

    expect(Store::withTrashed()->where('slug', 'prime-trading-co')->exists())->toBeFalse()
        ->and(Vendor::withTrashed()->whereKey($vendor->id)->exists())->toBeFalse();

    Artisan::call('db:seed', ['--class' => DemoCatalogSeeder::class]);

    expect(Store::where('slug', 'prime-trading-co')->count())->toBe(1);
});
