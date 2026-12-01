<?php

use App\Enums\AttributeInputType;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Language;
use App\Models\Setting;
use Database\Seeders\CountryStateCitySeeder;
use Database\Seeders\CurrencySeeder;
use Database\Seeders\LanguageSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\VariationAttributeSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('role permission seeder creates the expected admin and vendor role presets', function () {
    (new RolePermissionSeeder)->run();

    expect(Role::where('name', 'Super Admin')->where('guard_name', 'admin')->exists())->toBeTrue()
        ->and(Role::where('name', 'Vendor Owner')->where('guard_name', 'vendor')->exists())->toBeTrue()
        ->and(Permission::where('guard_name', 'admin')->count())->toBeGreaterThan(0)
        ->and(Permission::where('guard_name', 'vendor')->count())->toBeGreaterThan(0);

    $superAdmin = Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first();
    $allAdminPermissions = Permission::where('guard_name', 'admin')->count();

    expect($superAdmin->permissions()->count())->toBe($allAdminPermissions);
});

test('role permission seeder is idempotent', function () {
    (new RolePermissionSeeder)->run();
    $firstRunCount = Role::count();

    (new RolePermissionSeeder)->run();

    expect(Role::count())->toBe($firstRunCount);
});

test('country state city seeder creates a usable geography set', function () {
    (new CountryStateCitySeeder)->run();

    $nigeria = Country::where('iso2', 'NG')->first();

    expect($nigeria)->not->toBeNull()
        ->and($nigeria->states)->not->toBeEmpty()
        ->and($nigeria->cities)->not->toBeEmpty();
});

test('currency seeder creates exactly one default currency', function () {
    (new CurrencySeeder)->run();

    expect(Currency::where('is_default', true)->count())->toBe(1)
        ->and(Currency::where('is_default', true)->value('code'))->toBe('NGN')
        ->and((float) Currency::where('code', 'NGN')->first()->exchangeRate->rate)->toBe(1.0);
});

test('language seeder creates exactly one default language and at least one RTL language', function () {
    (new LanguageSeeder)->run();

    expect(Language::where('is_default', true)->count())->toBe(1)
        ->and(Language::where('direction', 'rtl')->count())->toBeGreaterThan(0);
});

test('language seeder only activates English — the others have no translated content behind them yet', function () {
    (new LanguageSeeder)->run();

    expect(Language::where('is_active', true)->pluck('code')->all())->toBe(['en']);
});

test('settings seeder seeds the baseline platform settings', function () {
    (new SettingsSeeder)->run();

    expect(Setting::where('key', 'app.default_currency')->value('value'))->toBe('NGN');
});

test('variation attribute seeder creates Weight, Size and Color as variation-eligible attributes', function () {
    (new VariationAttributeSeeder)->run();

    $weight = Attribute::where('slug', 'weight')->first();
    $size = Attribute::where('slug', 'size')->first();
    $color = Attribute::where('slug', 'color')->first();

    expect($weight)->not->toBeNull()
        ->and($weight->input_type)->toBe(AttributeInputType::Select)
        ->and($weight->is_variation)->toBeTrue()
        ->and($weight->values()->pluck('value')->all())->toContain('250g', '500g', '1kg', '2kg', '5kg')
        ->and($size)->not->toBeNull()
        ->and($size->input_type)->toBe(AttributeInputType::Select)
        ->and($size->is_variation)->toBeTrue()
        // All four unit systems the site owner asked for are represented.
        ->and($size->values()->pluck('value')->all())->toContain('30cm', '12in', '2ft', '2m')
        ->and($color)->not->toBeNull()
        ->and($color->input_type)->toBe(AttributeInputType::Swatch)
        ->and($color->is_variation)->toBeTrue();

    $red = $color->values()->where('value', 'Red')->first();
    expect($red)->not->toBeNull()
        ->and($red->color_code)->toBe('#FF0000');
});

test('variation attribute seeder is idempotent and fills in gaps without duplicating existing rows', function () {
    (new VariationAttributeSeeder)->run();
    $attributeCount = Attribute::count();
    $valueCount = AttributeValue::count();

    // Simulate an admin having already added one extra Color value by hand.
    $color = Attribute::where('slug', 'color')->firstOrFail();
    $color->values()->create(['value' => 'Teal', 'slug' => 'teal', 'color_code' => '#008080', 'sort_order' => 99]);

    (new VariationAttributeSeeder)->run();

    expect(Attribute::count())->toBe($attributeCount)
        ->and(AttributeValue::count())->toBe($valueCount + 1)
        ->and($color->values()->where('slug', 'teal')->exists())->toBeTrue();
});
