<?php

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Filament\Vendor\Resources\Products\Pages\CreateProduct;
use App\Filament\Vendor\Resources\Products\Pages\EditProduct;
use App\Filament\Vendor\Resources\Products\Pages\ListProducts;
use App\Filament\Vendor\Resources\Products\RelationManagers\TranslationsRelationManager;
use App\Filament\Vendor\Resources\Products\RelationManagers\VariationsRelationManager;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Category;
use App\Models\Language;
use App\Models\Product;
use App\Models\ProductTag;
use App\Models\ProductVariation;
use App\Models\Store;
use App\Models\Vendor;
use App\Models\Warehouse;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\VariationAttributeSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Schemas\Schema;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    (new RolePermissionSeeder)->run();
    Filament::setCurrentPanel('vendor');
});

test('vendor owner can load their product catalog pages', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $category = Category::factory()->create();
    $product = Product::factory()->for($vendor)->create();
    $product->categories()->attach($category->id);

    $this->actingAs($vendor->user, 'vendor')->get('/vendor/products')->assertOk();
    $this->actingAs($vendor->user, 'vendor')->get('/vendor/products/create')->assertOk();
    $this->actingAs($vendor->user, 'vendor')->get("/vendor/products/{$product->id}/edit")->assertOk();
});

test('a vendor cannot open another vendors product edit page', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();

    $otherVendor = Vendor::factory()->create();
    Store::factory()->for($otherVendor)->create();
    $otherProduct = Product::factory()->for($otherVendor)->create();

    $this->actingAs($vendor->user, 'vendor')
        ->get("/vendor/products/{$otherProduct->id}/edit")->assertNotFound();
});

test('a vendor can create a product with categories, tags and images through the form', function () {
    Storage::fake('public');

    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $warehouse = Warehouse::create(['vendor_id' => $vendor->id, 'name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);

    $categoryA = Category::factory()->create();
    $categoryB = Category::factory()->create();
    $tag = ProductTag::factory()->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(CreateProduct::class)
        ->fillForm([
            'name' => 'Test Widget',
            'slug' => 'test-widget',
            'sku' => 'WIDGET-1',
            'type' => ProductType::Simple->value,
            'categories' => [$categoryA->id, $categoryB->id],
            'tags' => [$tag->id],
            'price' => 19.99,
            'stock_quantity' => 5,
            'stock_status' => 'in_stock',
            'images' => [UploadedFile::fake()->image('widget.jpg')->store('tmp-product-media', 'public')],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::where('slug', 'test-widget')->firstOrFail();

    expect($product->vendor_id)->toBe($vendor->id)
        ->and($product->status)->toBe(ProductStatus::Draft)
        ->and($product->price)->toBe(1999)
        ->and($product->categories()->pluck('categories.id')->sort()->values()->all())
        ->toEqual(collect([$categoryA->id, $categoryB->id])->sort()->values()->all())
        ->and($product->tags()->pluck('product_tags.id')->all())->toEqual([$tag->id])
        ->and($product->getMedia('images'))->toHaveCount(1);

    // Without this, the product's stock_quantity/stock_status are just
    // whatever the form fields said, with no real WarehouseStock backing
    // them — every "add to cart" attempt on it would fail.
    $stock = $product->warehouseStocks()->first();
    expect($stock)->not->toBeNull()
        ->and($stock->warehouse_id)->toBe($warehouse->id)
        ->and($stock->on_hand)->toBe(5);
});

test('a vendor can attach a product video through the form, and a later upload replaces it', function () {
    Storage::fake('public');

    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm([
            'video' => [UploadedFile::fake()->create('walkthrough.mp4', 2048, 'video/mp4')->store('tmp-product-media', 'public')],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->getMedia('videos'))->toHaveCount(1);
    $firstVideoUrl = $product->getFirstMediaUrl('videos');

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm([
            'video' => [UploadedFile::fake()->create('walkthrough-2.mp4', 2048, 'video/mp4')->store('tmp-product-media', 'public')],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $product->refresh();
    expect($product->getMedia('videos'))->toHaveCount(1)
        ->and($product->getFirstMediaUrl('videos'))->not->toBe($firstVideoUrl);
});

test('a vendor can submit a draft product for review from the table', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->draft()->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(ListProducts::class)
        ->callTableAction('submitForReview', $product);

    expect($product->fresh()->status)->toBe(ProductStatus::PendingApproval);
});

test('the submit for review action is hidden for a published product', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(ListProducts::class)
        ->assertTableActionHidden('submitForReview', $product);
});

test('a vendor can add a variation with attribute values through the relation manager', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->variable()->create();

    $attribute = Attribute::factory()->create(['is_variation' => true]);
    $value = AttributeValue::factory()->for($attribute)->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VariationsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditProduct::class,
        ])
        ->callTableAction('create', data: [
            'sku' => 'VAR-1',
            'price' => 9.99,
            'stock_quantity' => 3,
            'attributeValues' => [$value->id],
        ]);

    expect($product->variations()->count())->toBe(1)
        ->and($product->variations()->first()->price)->toBe(999)
        ->and($product->variations()->first()->attributeValues()->pluck('attribute_values.id')->all())
        ->toEqual([$value->id]);
});

test('a vendor can build a variable product from the seeded Weight, Size and Color attributes, and the color swatch renders', function () {
    (new VariationAttributeSeeder)->run();

    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->variable()->create();

    $weight = Attribute::where('slug', 'weight')->firstOrFail();
    $size = Attribute::where('slug', 'size')->firstOrFail();
    $color = Attribute::where('slug', 'color')->firstOrFail();

    $halfKilo = $weight->values()->where('value', '500g')->firstOrFail();
    $oneKilo = $weight->values()->where('value', '1kg')->firstOrFail();
    $thirtyCm = $size->values()->where('value', '30cm')->firstOrFail();
    $twelveIn = $size->values()->where('value', '12in')->firstOrFail();
    $red = $color->values()->where('value', 'Red')->firstOrFail();
    $blue = $color->values()->where('value', 'Blue')->firstOrFail();

    $component = Livewire::actingAs($vendor->user, 'vendor')
        ->test(VariationsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditProduct::class,
        ]);

    // The Color attribute's checkbox options render a colored swatch
    // using color_code, not just the plain value text — this is the
    // actual UI gap this test is here to catch a regression of. Checked
    // directly against the form schema (rather than the fully rendered
    // Livewire HTML, which teleports the mounted action's modal content
    // out of the initial render and isn't reliably assertable here).
    $checkboxList = collect((new VariationsRelationManager)->form(Schema::make())->getComponents())
        ->first(fn ($c) => $c instanceof CheckboxList);
    expect($checkboxList)->not->toBeNull();
    expect((string) $checkboxList->getOptionLabelFromRecord($red))->toContain($red->color_code);
    expect((string) $checkboxList->getOptionLabelFromRecord($halfKilo))->toBe($halfKilo->value);

    $component
        ->callTableAction('create', data: [
            'sku' => 'VAR-500G-30CM-RED',
            'price' => 29.99,
            'stock_quantity' => 4,
            'attributeValues' => [$halfKilo->id, $thirtyCm->id, $red->id],
        ])
        ->callTableAction('create', data: [
            'sku' => 'VAR-1KG-12IN-BLUE',
            'price' => 34.99,
            'stock_quantity' => 2,
            'attributeValues' => [$oneKilo->id, $twelveIn->id, $blue->id],
        ]);

    expect($product->variations()->count())->toBe(2);

    $redVariation = $product->variations()->where('sku', 'VAR-500G-30CM-RED')->firstOrFail();
    $blueVariation = $product->variations()->where('sku', 'VAR-1KG-12IN-BLUE')->firstOrFail();

    expect($redVariation->attributeValues()->pluck('attribute_values.id')->sort()->values()->all())
        ->toEqual(collect([$halfKilo->id, $thirtyCm->id, $red->id])->sort()->values()->all())
        ->and($blueVariation->attributeValues()->pluck('attribute_values.id')->sort()->values()->all())
        ->toEqual(collect([$oneKilo->id, $twelveIn->id, $blue->id])->sort()->values()->all())
        ->and($redVariation->attributeValues()->whereHas('attribute', fn ($q) => $q->where('slug', 'color'))->first()->color_code)
        ->toBe('#FF0000');

    // The storefront product page (resources/views/storefront/products/show.blade.php)
    // and the mobile/API side both read product->variations->attributeValues,
    // so this confirms the whole chain renders what was actually picked.
    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertSee('500g')
        ->assertSee('30cm')
        ->assertSee('Red')
        ->assertSee($red->color_code, escape: false);
});

test('a new variation is seeded with a real WarehouseStock row, not just a cosmetic stock_quantity', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $warehouse = Warehouse::create(['vendor_id' => $vendor->id, 'name' => 'Main', 'code' => 'MAIN', 'is_default' => true]);
    $product = Product::factory()->for($vendor)->variable()->create();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VariationsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditProduct::class,
        ])
        ->callTableAction('create', data: [
            'sku' => 'VAR-STOCK',
            'price' => 9.99,
            'stock_quantity' => 7,
        ]);

    $variation = $product->variations()->where('sku', 'VAR-STOCK')->firstOrFail();
    $stock = $variation->warehouseStocks()->first();

    expect($stock)->not->toBeNull()
        ->and($stock->warehouse_id)->toBe($warehouse->id)
        ->and($stock->on_hand)->toBe(7);
});

test('a vendor can attach a photo to a variation, and a later upload replaces it', function () {
    Storage::fake('public');

    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->variable()->create();
    $variation = ProductVariation::factory()->create(['product_id' => $product->id, 'sku' => 'VAR-PHOTO']);

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VariationsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditProduct::class,
        ])
        ->callTableAction('edit', $variation, data: [
            'sku' => $variation->sku,
            'price' => 9.99,
            'stock_quantity' => 3,
            'image' => [UploadedFile::fake()->image('swatch.jpg')->store('tmp-product-media', 'public')],
        ]);

    expect($variation->fresh()->getMedia('images'))->toHaveCount(1);
    $firstUrl = $variation->fresh()->getFirstMediaUrl('images');

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(VariationsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditProduct::class,
        ])
        ->callTableAction('edit', $variation, data: [
            'sku' => $variation->sku,
            'price' => 9.99,
            'stock_quantity' => 3,
            'image' => [UploadedFile::fake()->image('swatch-2.jpg')->store('tmp-product-media', 'public')],
        ]);

    $variation->refresh();
    expect($variation->getMedia('images'))->toHaveCount(1)
        ->and($variation->getFirstMediaUrl('images'))->not->toBe($firstUrl);
});

test('a vendor can add a translation for their product through the relation manager', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->for($vendor)->create();

    $language = Language::factory()->create(['code' => 'fr']);

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(TranslationsRelationManager::class, [
            'ownerRecord' => $product,
            'pageClass' => EditProduct::class,
        ])
        ->callTableAction('create', data: [
            'language_id' => $language->id,
            'name' => 'Nom Français',
            'short_description' => 'Courte description',
        ]);

    expect($product->translations()->count())->toBe(1)
        ->and($product->translatedName('fr'))->toBe('Nom Français');
});
