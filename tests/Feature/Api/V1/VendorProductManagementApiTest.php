<?php

use App\Enums\StockStatus;
use App\Enums\StoreStaffStatus;
use App\Enums\UserType;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductTag;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    (new RolePermissionSeeder)->run();
    Storage::fake('public');
});

test('a vendor can create a product with images, categories and tags', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $category = Category::factory()->create();
    $tag = ProductTag::factory()->create();

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'A Brand New Product',
            'price' => 1500,
            'stock_status' => 'in_stock',
            'categories' => [$category->id],
            'tags' => [$tag->id],
            'images' => [UploadedFile::fake()->image('cover.jpg')],
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.name', 'A Brand New Product')
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.price.amount', 1500);

    $product = Product::where('name', 'A Brand New Product')->firstOrFail();
    expect($product->vendor_id)->toBe($vendor->id)
        ->and($product->categories->pluck('id')->all())->toBe([$category->id])
        ->and($product->tags->pluck('id')->all())->toBe([$tag->id])
        ->and($product->getMedia('images'))->toHaveCount(1);
});

test('a vendor can attach a product video when creating a product', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'Land Listing',
            'price' => 500000,
            'stock_status' => 'in_stock',
            'video' => UploadedFile::fake()->create('walkthrough.mp4', 2048, 'video/mp4'),
        ]);

    $response->assertCreated()
        ->assertJsonPath('data.video_url', fn ($url) => filled($url));

    $product = Product::where('name', 'Land Listing')->firstOrFail();
    expect($product->getMedia('videos'))->toHaveCount(1);
});

test('a non-video file is rejected for the video field', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'Bad Video Product',
            'price' => 1000,
            'stock_status' => 'in_stock',
            'video' => UploadedFile::fake()->create('not-a-video.txt', 10, 'text/plain'),
        ]);

    $response->assertStatus(422)->assertJsonValidationErrors('video');
});

test('a new product is seeded with a real WarehouseStock row matching its requested initial stock quantity', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $warehouse = Warehouse::create(['vendor_id' => $vendor->id, 'name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'Well Stocked Product',
            'price' => 1500,
            'stock_status' => 'in_stock',
            'stock_quantity' => 25,
        ]);

    $response->assertCreated();

    $product = Product::where('name', 'Well Stocked Product')->firstOrFail();
    $stock = $product->warehouseStocks()->first();

    expect($stock)->not->toBeNull()
        ->and($stock->warehouse_id)->toBe($warehouse->id)
        ->and($stock->on_hand)->toBe(25)
        ->and($product->stock_quantity)->toBe(25)
        ->and($product->stock_status)->toBe(StockStatus::InStock);
});

test('leaving stock quantity blank on a new manage_stock product never leaves it null — it becomes a real, consistent zero', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    Warehouse::create(['vendor_id' => $vendor->id, 'name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    // The exact real-world scenario that broke "Add to Cart": a vendor
    // leaves the stock quantity field blank but the status defaults to
    // "in_stock" — before this fix, stock_quantity stayed null while
    // stock_status stayed in_stock, so the product looked purchasable but
    // every add-to-cart attempt failed with "Only  left in stock."
    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'Blank Quantity Product',
            'price' => 1500,
            'stock_status' => 'in_stock',
        ]);

    $response->assertCreated();

    $product = Product::where('name', 'Blank Quantity Product')->firstOrFail();

    expect($product->stock_quantity)->toBe(0)
        ->and($product->stock_status)->toBe(StockStatus::OutOfStock);
});

test('an omitted slug is auto-derived and de-duplicated', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    Product::factory()->create(['slug' => 'cool-widget']);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'Cool Widget',
            'price' => 500,
            'stock_status' => 'in_stock',
        ]);

    $response->assertCreated();
    expect($response->json('data.slug'))->toBe('cool-widget-1');
});

test('creating a product without a name is rejected', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', ['price' => 500, 'stock_status' => 'in_stock'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('name');
});

test('a store staff member without store.products.manage cannot create a product', function () {
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->create(['vendor_id' => $vendor->id]);

    $staffUser = User::factory()->create(['user_type' => UserType::VendorStaff]);
    StoreStaff::factory()->create(['store_id' => $store->id, 'user_id' => $staffUser->id, 'status' => StoreStaffStatus::Active]);
    $token = $staffUser->createToken('t', ['vendor:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', ['name' => 'Nope', 'price' => 500, 'stock_status' => 'in_stock'])
        ->assertForbidden();
});

test('a store staff member with store.products.manage can create a product', function () {
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->create(['vendor_id' => $vendor->id]);

    $staffUser = User::factory()->create(['user_type' => UserType::VendorStaff]);
    StoreStaff::factory()->create(['store_id' => $store->id, 'user_id' => $staffUser->id, 'status' => StoreStaffStatus::Active]);
    $staffUser->givePermissionTo(Permission::where('name', 'store.products.manage')->where('guard_name', 'vendor')->first());
    $token = $staffUser->createToken('t', ['vendor:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', ['name' => 'Staff Made Product', 'price' => 500, 'stock_status' => 'in_stock'])
        ->assertCreated();

    expect(Product::where('name', 'Staff Made Product')->first()?->vendor_id)->toBe($vendor->id);
});

test('a vendor can delete their own product', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $product = Product::factory()->create(['vendor_id' => $vendor->id]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/vendor/products/{$product->id}")
        ->assertOk();

    expect(Product::withTrashed()->find($product->id)->trashed())->toBeTrue();
});

test('a vendor cannot delete another vendor\'s product', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $otherVendor = Vendor::factory()->create();
    $otherProduct = Product::factory()->create(['vendor_id' => $otherVendor->id]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/v1/vendor/products/{$otherProduct->id}")
        ->assertForbidden();

    expect(Product::find($otherProduct->id))->not->toBeNull();
});

test('a vendor can create a variable product without a base price or stock status', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/vendor/products', [
            'name' => 'Variable Widget',
            'type' => 'variable',
        ]);

    $response->assertCreated()->assertJsonPath('data.type', 'variable');
    expect(Product::where('name', 'Variable Widget')->firstOrFail()->price)->toBeNull();
});

test('a vendor can update a simple product\'s price', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;
    $product = Product::factory()->create(['vendor_id' => $vendor->id, 'price' => 1000]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/vendor/products/{$product->id}", [
            'price' => 1500,
            'manage_stock' => true,
            'stock_status' => 'in_stock',
        ])
        ->assertOk()
        ->assertJsonPath('data.price.amount', 1500);

    expect($product->fresh()->price)->toBe(1500);
});

test('omitting price on a simple product update is rejected', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;
    $product = Product::factory()->create(['vendor_id' => $vendor->id, 'price' => 1000]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/vendor/products/{$product->id}", [
            'manage_stock' => true,
            'stock_status' => 'in_stock',
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('price');
});

/**
 * Regression coverage for a real bug: this endpoint required price,
 * manage_stock and stock_status unconditionally, with no exemption for
 * Variable products like store() already has via required_unless:type,
 * variable — forcing the mobile app's edit form to always collect and
 * submit a price for a Variable product just to avoid a 422, even
 * though Product::displayPrice() ignores it for that type and the
 * storefront shows "--" until real per-variation prices are set.
 */
test('a vendor can update a variable product\'s description without supplying a price', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;
    $product = Product::factory()->variable()->create(['vendor_id' => $vendor->id]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/vendor/products/{$product->id}", [
            'description' => 'Comes in several colours and weights.',
        ])
        ->assertOk()
        ->assertJsonPath('data.description', 'Comes in several colours and weights.');

    expect($product->fresh()->price)->toBeNull();
});

test('sending a price when updating a variable product is rejected', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;
    $product = Product::factory()->variable()->create(['vendor_id' => $vendor->id]);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->patchJson("/api/v1/vendor/products/{$product->id}", ['price' => 2000])
        ->assertStatus(422)
        ->assertJsonValidationErrors('price');
});
