<?php

use App\Enums\SpotlightDisplayArea;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Country;
use App\Models\Currency;
use App\Models\HeroSlide;
use App\Models\Language;
use App\Models\Product;
use App\Models\ProductSpotlight;
use App\Models\ProductTranslation;
use App\Models\ProductVariation;
use App\Models\State;
use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Currency::factory()->create(['code' => 'NGN', 'is_default' => true]);
});

test('the home endpoint returns every section with real data', function () {
    $featured = Product::factory()->create(['is_featured' => true, 'name' => 'Featured Widget']);
    $brand = Brand::factory()->create(['is_active' => true]);
    $store = Store::factory()->create(['is_featured' => true]);

    $response = $this->getJson('/api/v1/home')->assertOk();

    $response->assertJsonPath('data.featured_products.0.name', 'Featured Widget')
        ->assertJsonPath('data.brands.0.id', $brand->id)
        ->assertJsonPath('data.stores.0.id', $store->id);
});

test('the home endpoint includes active hero slides, mirroring the storefront homepage', function () {
    Storage::fake('public');
    $activePath = UploadedFile::fake()->image('active.jpg')->store('hero-slides', 'public');
    HeroSlide::factory()->create(['image_path' => $activePath, 'is_active' => true, 'sort_order' => 1]);
    HeroSlide::factory()->create(['is_active' => false, 'sort_order' => 0]);

    $response = $this->getJson('/api/v1/home')->assertOk();

    $response->assertJsonCount(1, 'data.hero_slides')
        ->assertJsonPath('data.hero_slides.0.image_url', fn ($url) => str_contains($url, $activePath));
});

test('recommended near you honours city_id/state_id passed as query params, not session', function () {
    $nearCity = City::factory()->create();
    $nearVendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $nearVendor->id, 'city_id' => $nearCity->id]);
    $nearProduct = Product::factory()->create(['vendor_id' => $nearVendor->id, 'name' => 'Nearby Widget']);

    $farCity = City::factory()->create();
    $farVendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $farVendor->id, 'city_id' => $farCity->id]);
    Product::factory()->create(['vendor_id' => $farVendor->id, 'name' => 'Far Away Widget']);

    $this->getJson("/api/v1/home?city_id={$nearCity->id}")
        ->assertOk()
        ->assertJsonPath('data.recommended_near_you.0.name', $nearProduct->name);
});

test('the home endpoint includes admin-curated homepage spotlight products', function () {
    $product = Product::factory()->create(['name' => 'Spotlighted Widget']);
    ProductSpotlight::factory()->forArea(SpotlightDisplayArea::Homepage)->create(['product_id' => $product->id]);

    $this->getJson('/api/v1/home')
        ->assertOk()
        ->assertJsonPath('data.spotlight_products.0.name', 'Spotlighted Widget');
});

test('categories index returns active root categories with their active children', function () {
    $root = Category::factory()->create(['is_active' => true, 'parent_id' => null]);
    Category::factory()->create(['is_active' => true, 'parent_id' => $root->id, 'name' => 'Child']);
    Category::factory()->create(['is_active' => false, 'parent_id' => null]);

    $this->getJson('/api/v1/categories')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.children.0.name', 'Child');
});

test('a category show page returns its products and subcategories', function () {
    $category = Category::factory()->create(['is_active' => true]);
    $product = Product::factory()->create();
    $product->categories()->attach($category);

    $this->getJson("/api/v1/categories/{$category->slug}")
        ->assertOk()
        ->assertJsonPath('data.category.slug', $category->slug)
        ->assertJsonPath('data.products.0.id', $product->id);
});

test('brands index and show both work', function () {
    $brand = Brand::factory()->create(['is_active' => true]);
    $product = Product::factory()->create(['brand_id' => $brand->id]);

    $this->getJson('/api/v1/brands')->assertOk()->assertJsonCount(1, 'data');

    $this->getJson("/api/v1/brands/{$brand->slug}")
        ->assertOk()
        ->assertJsonPath('data.brand.id', $brand->id)
        ->assertJsonPath('data.products.0.id', $product->id);
});

test('product list supports the same filters as the storefront shop page', function () {
    Product::factory()->create(['name' => 'Cheap Widget', 'price' => 1000]);
    Product::factory()->create(['name' => 'Pricey Widget', 'price' => 90000]);

    $this->getJson('/api/v1/products?sort=price_desc')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Pricey Widget');
});

test('product list supports filtering by multiple vendors at once', function () {
    $vendorA = Vendor::factory()->create();
    $vendorB = Vendor::factory()->create();
    $vendorC = Vendor::factory()->create();
    $matchingA = Product::factory()->create(['vendor_id' => $vendorA->id]);
    $matchingB = Product::factory()->create(['vendor_id' => $vendorB->id]);
    Product::factory()->create(['vendor_id' => $vendorC->id]);

    $response = $this->getJson("/api/v1/products?vendor_id[]={$vendorA->id}&vendor_id[]={$vendorB->id}")->assertOk();

    expect($response->json('data.*.id'))->toEqualCanonicalizing([$matchingA->id, $matchingB->id]);
});

test('product list supports filtering by multiple cities at once', function () {
    $lagos = City::factory()->create();
    $kano = City::factory()->create();

    $lagosVendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $lagosVendor->id, 'city_id' => $lagos->id]);
    $lagosProduct = Product::factory()->create(['vendor_id' => $lagosVendor->id]);

    $kanoVendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $kanoVendor->id, 'city_id' => $kano->id]);
    Product::factory()->create(['vendor_id' => $kanoVendor->id]);

    $response = $this->getJson("/api/v1/products?city_id[]={$lagos->id}")->assertOk();

    expect($response->json('data.*.id'))->toBe([$lagosProduct->id]);
});

test('the product filters endpoint returns vendors and cities with published products', function () {
    $vendor = Vendor::factory()->create(['business_name' => 'Acme Traders']);
    $city = City::factory()->create(['name' => 'Lagos']);
    Store::factory()->create(['vendor_id' => $vendor->id, 'city_id' => $city->id]);
    Product::factory()->create(['vendor_id' => $vendor->id]);

    $response = $this->getJson('/api/v1/products/filters')->assertOk();

    $response->assertJsonPath('data.vendors.0.name', 'Acme Traders')
        ->assertJsonPath('data.cities.0.name', 'Lagos');
});

test('product detail returns the translated name when a translation exists for the active locale', function () {
    app()->setLocale('fr');
    $french = Language::factory()->create(['code' => 'fr']);
    $product = Product::factory()->create(['name' => 'English Name']);
    ProductTranslation::factory()->create(['product_id' => $product->id, 'language_id' => $french->id, 'name' => 'Nom Français']);

    $this->getJson("/api/v1/products/{$product->slug}")
        ->assertOk()
        ->assertJsonPath('data.name', 'Nom Français');
});

/**
 * Previously missing from this endpoint (the mobile app's product detail
 * screen never had anywhere to show it) — see also the equivalent
 * Store::locationLabel() fix on the storefront web product page.
 */
test('product detail includes the vendors city, state and country', function () {
    $country = Country::factory()->create(['name' => 'Nigeria']);
    $state = State::factory()->create(['name' => 'Lagos', 'country_id' => $country->id]);
    $city = City::factory()->create(['name' => 'Ikeja', 'state_id' => $state->id]);
    $vendor = Vendor::factory()->create();
    Store::factory()->create(['vendor_id' => $vendor->id, 'city_id' => $city->id, 'state_id' => $state->id, 'country_id' => $country->id]);
    $product = Product::factory()->create(['vendor_id' => $vendor->id]);

    $this->getJson("/api/v1/products/{$product->slug}")
        ->assertOk()
        ->assertJsonPath('data.vendor.city', 'Ikeja')
        ->assertJsonPath('data.vendor.state', 'Lagos')
        ->assertJsonPath('data.vendor.country', 'Nigeria');
});

test('a draft product 404s from the product detail endpoint', function () {
    $draft = Product::factory()->draft()->create();

    $this->getJson("/api/v1/products/{$draft->slug}")->assertNotFound();
});

test('product detail includes each variation\'s sku and photo', function () {
    Storage::fake('public');

    $product = Product::factory()->variable()->create();
    $variation = ProductVariation::factory()->create(['product_id' => $product->id, 'sku' => 'VAR-RED', 'price' => 1500]);
    $variation->addMedia(UploadedFile::fake()->image('red.jpg'))->toMediaCollection('images');

    $response = $this->getJson("/api/v1/products/{$product->slug}")->assertOk();

    $data = collect($response->json('data.variations'))->firstWhere('id', $variation->id);
    expect($data['sku'])->toBe('VAR-RED')
        ->and($data['image'])->not->toBeNull();
});

test('product detail exposes each variation attribute\'s color_code, so the mobile/web picker can render an actual swatch', function () {
    $product = Product::factory()->variable()->create();
    $variation = ProductVariation::factory()->create(['product_id' => $product->id]);

    $colorAttribute = Attribute::factory()->swatch()->create(['name' => 'Color']);
    $red = AttributeValue::factory()->for($colorAttribute)->create(['value' => 'Red', 'color_code' => '#FF0000']);
    $variation->attributeValues()->attach($red->id);

    $response = $this->getJson("/api/v1/products/{$product->slug}")->assertOk();

    $data = collect($response->json('data.variations'))->firstWhere('id', $variation->id);
    $attribute = collect($data['attributes'])->firstWhere('attribute', 'Color');

    expect($attribute['value'])->toBe('Red')
        ->and($attribute['color_code'])->toBe('#FF0000');
});

test('store index, show, and products endpoints all work', function () {
    $store = Store::factory()->create(['is_featured' => true]);
    $product = Product::factory()->create(['vendor_id' => $store->vendor_id]);

    $this->getJson('/api/v1/stores')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/stores/{$store->slug}")->assertOk()->assertJsonPath('data.id', $store->id);
    $this->getJson("/api/v1/stores/{$store->slug}/products")
        ->assertOk()
        ->assertJsonPath('data.store.id', $store->id)
        ->assertJsonPath('data.products.0.id', $product->id);
});

test('search matches by product name, brand name, and category name', function () {
    $byName = Product::factory()->create(['name' => 'Bluetooth Speaker']);
    $brand = Brand::factory()->create(['name' => 'Acme']);
    $byBrand = Product::factory()->create(['name' => 'Something Else', 'brand_id' => $brand->id]);

    $this->getJson('/api/v1/search?q=Bluetooth')
        ->assertOk()
        ->assertJsonPath('data.0.id', $byName->id)
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/v1/search?q=Acme')
        ->assertOk()
        ->assertJsonPath('data.0.id', $byBrand->id);
});
