<?php

use App\Enums\VendorApplicationStatus;
use App\Models\Currency;
use App\Models\Order;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorApplication;
use App\Models\VendorSubscriptionPlan;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\VendorSubscriptionPlanSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Storage::fake('local');
    (new SettingsSeeder)->run();
    (new RolePermissionSeeder)->run();
    (new VendorSubscriptionPlanSeeder)->run();
});

function submitVendorApplication(array $overrides = []): TestResponse
{
    $data = array_merge([
        'full_name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'phone' => '+15551234567',
        'business_name' => 'Jane Co',
        'store_name' => 'Jane Store',
        'store_description' => 'We sell things',
        'bank_name' => 'First Bank',
        'bank_account_name' => 'Jane Doe',
        'bank_account_number' => '1234567890',
        'identity_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
        'business_registration_document' => UploadedFile::fake()->create('reg.pdf', 100, 'application/pdf'),
        'terms' => '1',
    ], $overrides);

    return test()->post('/vendor/register', $data);
}

test('the registration form shows paid plan prices in the store base currency, not bare numbers', function () {
    Currency::factory()->create(['code' => 'NGN', 'symbol' => '₦', 'is_default' => true]);
    VendorSubscriptionPlan::factory()->create(['name' => 'Pro', 'price' => 2900, 'is_active' => true]);

    $this->get(route('vendor.register'))
        ->assertOk()
        ->assertSee('₦29.00');
});

test('a complete application is accepted and stored as pending under manual approval', function () {
    $response = submitVendorApplication();

    $response->assertRedirect(route('vendor.register.submitted'));

    $application = VendorApplication::where('email', 'jane@example.com')->firstOrFail();
    expect($application->status)->toBe(VendorApplicationStatus::Pending)
        ->and($application->documents()->count())->toBe(2)
        ->and($application->documents()->pluck('vendor_id')->filter()->isEmpty())->toBeTrue();
});

test('automatic approval mode provisions the vendor immediately', function () {
    Setting::where('key', 'vendor.approval_mode')->update(['value' => 'automatic']);

    submitVendorApplication(['email' => 'auto@example.com']);

    $application = VendorApplication::where('email', 'auto@example.com')->firstOrFail();
    expect($application->status)->toBe(VendorApplicationStatus::Approved)
        ->and($application->vendor_id)->not->toBeNull()
        ->and($application->vendor->store)->not->toBeNull()
        ->and($application->vendor->user->email)->toBe('auto@example.com');
});

test('agent info is optional but is stored when provided', function () {
    submitVendorApplication([
        'email' => 'withagent@example.com',
        'agent_id_number' => 'AGT-001',
        'agent_full_name' => 'Kunle Agent',
        'agent_phone' => '+2348012345678',
    ]);

    $application = VendorApplication::where('email', 'withagent@example.com')->firstOrFail();
    expect($application->agent_id_number)->toBe('AGT-001')
        ->and($application->agent_full_name)->toBe('Kunle Agent')
        ->and($application->agent_phone)->toBe('+2348012345678');
});

test('an application submitted without agent info still succeeds', function () {
    submitVendorApplication(['email' => 'noagent@example.com']);

    $application = VendorApplication::where('email', 'noagent@example.com')->firstOrFail();
    expect($application->agent_id_number)->toBeNull()
        ->and($application->agent_full_name)->toBeNull()
        ->and($application->agent_phone)->toBeNull();
});

test('an application without accepting terms is rejected with a validation error', function () {
    $response = submitVendorApplication(['terms' => null]);

    $response->assertSessionHasErrors('terms');
    expect(VendorApplication::where('email', 'jane@example.com')->exists())->toBeFalse();
});

test('an application with an email already used by an existing account is rejected', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $response = submitVendorApplication(['email' => 'taken@example.com']);

    $response->assertSessionHasErrors('email');
});

test('an application with a phone number already used by an existing account is rejected', function () {
    User::factory()->create(['phone' => '+15551234567']);

    $response = submitVendorApplication(['email' => 'newphoneconflict@example.com']);

    $response->assertSessionHasErrors('phone');
});

test('an application with an email still pending review is rejected', function () {
    VendorApplication::factory()->create(['email' => 'pending@example.com']);

    $response = submitVendorApplication(['email' => 'pending@example.com']);

    $response->assertSessionHasErrors('email');
});

test('an application with an email tied to a live approved vendor is rejected', function () {
    $vendor = Vendor::factory()->create();
    VendorApplication::factory()->approved()->create(['email' => 'live@example.com', 'vendor_id' => $vendor->id]);

    $response = submitVendorApplication(['email' => 'live@example.com']);

    $response->assertSessionHasErrors('email');
});

test('an email from a rejected application can apply again', function () {
    VendorApplication::factory()->rejected()->create(['email' => 'rejected@example.com']);

    $response = submitVendorApplication(['email' => 'rejected@example.com']);

    $response->assertRedirect(route('vendor.register.submitted'));
    expect(VendorApplication::where('email', 'rejected@example.com')->where('status', VendorApplicationStatus::Pending)->exists())->toBeTrue();
});

test('an email from an approved application whose vendor account was permanently deleted can apply again', function () {
    $vendor = Vendor::factory()->create();
    $application = VendorApplication::factory()->approved()->create(['email' => 'reapply@example.com', 'vendor_id' => $vendor->id]);
    $vendor->forceDelete();
    expect($application->refresh()->vendor_id)->toBeNull();

    $response = submitVendorApplication(['email' => 'reapply@example.com']);

    $response->assertRedirect(route('vendor.register.submitted'));
});

/**
 * Regression coverage for a real production report: a vendor was deleted
 * directly via phpMyAdmin — a raw database delete, which (unlike the admin
 * dashboard's "Force Delete" action) never runs Vendor::forceDeleting()'s
 * cascade, since that cascade is App-level PHP code hooked onto Eloquent's
 * delete event, not a database trigger; a query-builder/raw SQL delete skips
 * Eloquent entirely. That leaves a ghost users row behind — the vendor
 * profile is gone, but the login account (and therefore its email) isn't —
 * which permanently blocks the same email from registering again, exactly
 * matching "I deleted it in phpMyAdmin but it still says the email is
 * taken." See App\Console\Commands\RepairOrphanedVendorAccounts.
 */
test('an email left behind by a raw database delete still blocks re-registration', function () {
    $vendor = Vendor::factory()->create(['user_id' => User::factory()->vendorOwner()->create(['email' => 'rawdelete@example.com'])->id]);

    DB::table('vendors')->where('id', $vendor->id)->delete();

    expect(User::where('email', 'rawdelete@example.com')->exists())->toBeTrue();

    $response = submitVendorApplication(['email' => 'rawdelete@example.com']);

    $response->assertSessionHasErrors('email');
});

test('vendors:repair-orphaned-accounts frees up an email left behind by a raw database delete', function () {
    $vendor = Vendor::factory()->create(['user_id' => User::factory()->vendorOwner()->create(['email' => 'rawdelete2@example.com'])->id]);

    DB::table('vendors')->where('id', $vendor->id)->delete();

    // A dry run (the default) must report the problem without touching anything.
    $this->artisan('vendors:repair-orphaned-accounts', ['--email' => 'rawdelete2@example.com'])
        ->assertSuccessful();

    expect(User::where('email', 'rawdelete2@example.com')->exists())->toBeTrue();

    $this->artisan('vendors:repair-orphaned-accounts', ['--email' => 'rawdelete2@example.com', '--force' => true])
        ->assertSuccessful();

    expect(User::where('email', 'rawdelete2@example.com')->exists())->toBeFalse();

    submitVendorApplication(['email' => 'rawdelete2@example.com'])
        ->assertRedirect(route('vendor.register.submitted'));
});

/**
 * A second, independent way the same bug can appear: the vendor row is
 * genuinely gone, but vendor_applications.vendor_id (normally kept in sync
 * by a nullOnDelete foreign key) still points at it. This can only happen
 * when a delete bypasses foreign key enforcement entirely — e.g. phpMyAdmin's
 * "disable foreign key checks" option, commonly used to push a delete past
 * an FK error — so it isn't reproducible under this suite's own
 * (correctly-enforced) sqlite connection; vendors:repair-orphaned-accounts'
 * staleApplications branch exists for this as defense-in-depth and is
 * exercised directly here instead of via a real constraint-violating write.
 */
test("vendors:repair-orphaned-accounts' stale-application check correctly ignores a vendor_id that still points at a trashed-but-real vendor", function () {
    $vendor = Vendor::factory()->create();
    $application = VendorApplication::factory()->approved()->create(['email' => 'stillhasvendor@example.com', 'vendor_id' => $vendor->id]);
    $vendor->delete(); // a plain soft delete — the Vendor row still exists

    $this->artisan('vendors:repair-orphaned-accounts', ['--email' => 'stillhasvendor@example.com', '--force' => true])
        ->assertSuccessful();

    // Must NOT be cleared: the vendor is merely suspended/trashed, not gone —
    // clearing vendor_id here would wrongly let a suspended vendor's email
    // free up for re-registration while their account still exists.
    expect($application->refresh()->vendor_id)->toBe($vendor->id);
});

/**
 * Reproduces a production incident: a ghost vendor-owner who had also
 * placed a real order under the same login (orders.customer_id) could not
 * be deleted at all — orders.customer_id was restrictOnDelete before the
 * change_orders_customer_id_to_null_on_delete migration, so --force blew up
 * with an uncaught QueryException and halted the rest of the batch. Once
 * migrated (as this suite always is), the delete just nulls customer_id and
 * keeps the order's history intact; the command's try/catch around the
 * delete is additional defense-in-depth for any future FK this doesn't
 * anticipate, which is not independently reproducible here since no other
 * restrictOnDelete foreign key to users remains in the schema.
 */
test('vendors:repair-orphaned-accounts deletes a ghost vendor-owner who also placed a real order as a customer', function () {
    $user = User::factory()->vendorOwner()->create(['email' => 'ghostcustomer@example.com']);
    $order = Order::factory()->create(['customer_id' => $user->id]);

    $this->artisan('vendors:repair-orphaned-accounts', ['--email' => 'ghostcustomer@example.com', '--force' => true])
        ->assertSuccessful();

    expect(User::where('email', 'ghostcustomer@example.com')->exists())->toBeFalse()
        ->and($order->refresh()->customer_id)->toBeNull();
});

test('required documents must be uploaded', function () {
    $response = test()->post('/vendor/register', [
        'full_name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'business_name' => 'Jane Co',
        'store_name' => 'Jane Store',
        'bank_name' => 'First Bank',
        'bank_account_name' => 'Jane Doe',
        'bank_account_number' => '1234567890',
        'terms' => '1',
    ]);

    $response->assertSessionHasErrors(['identity_document', 'business_registration_document']);
});
