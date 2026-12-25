<?php

use App\Filament\Pages\TwoFactorAuthentication;
use App\Models\TwoFactorCredential;
use App\Models\User;
use App\Services\Auth\TwoFactorAuthenticationService;
use App\Support\Auth\TwoFactorSession;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

test('an admin without 2FA logs in exactly as before, no challenge step', function () {
    $admin = User::factory()->admin()->create();

    $this->post('/admin/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('filament.admin.pages.dashboard'));

    $this->assertAuthenticatedAs($admin, 'admin');
});

test('an admin can enable 2FA from the dashboard reminder page', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin, 'admin')
        ->test(TwoFactorAuthentication::class)
        ->assertSet('recoveryCodes', null);

    $credential = $admin->twoFactorCredential()->first();
    expect($credential)->not->toBeNull();
    expect($credential->isConfirmed())->toBeFalse();

    $validCode = (new Google2FA)->getCurrentOtp($credential->secret);

    Livewire::actingAs($admin, 'admin')
        ->test(TwoFactorAuthentication::class)
        ->set('code', $validCode)
        ->call('confirm')
        ->assertHasNoErrors();

    expect($admin->fresh()->hasTwoFactorEnabled())->toBeTrue();
});

test('once enabled, admin login redirects to the 2FA challenge before granting a session', function () {
    $admin = User::factory()->admin()->create();
    $secret = app(TwoFactorAuthenticationService::class)->generateSecret();
    TwoFactorCredential::create([
        'user_id' => $admin->id,
        'secret' => $secret,
        'confirmed_at' => now(),
    ]);

    $this->post('/admin/login', [
        'email' => $admin->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor.challenge'));

    $this->assertGuest('admin');

    $validCode = (new Google2FA)->getCurrentOtp($secret);

    $this->post('/two-factor-challenge', ['code' => $validCode])
        ->assertRedirect(route('filament.admin.pages.dashboard'));

    $this->assertAuthenticatedAs($admin, 'admin');
});

test('an admin can disable 2FA with their password', function () {
    $admin = User::factory()->admin()->create();
    TwoFactorCredential::create([
        'user_id' => $admin->id,
        'secret' => app(TwoFactorAuthenticationService::class)->generateSecret(),
        'confirmed_at' => now(),
    ]);

    Livewire::actingAs($admin, 'admin')
        ->test(TwoFactorAuthentication::class)
        ->set('password', 'password')
        ->call('disable')
        ->assertHasNoErrors();

    expect($admin->fresh()->hasTwoFactorEnabled())->toBeFalse();
});

test('the dashboard reminder widget only shows for an admin without 2FA enabled', function () {
    $withoutTwoFactor = User::factory()->admin()->create();
    $withTwoFactor = User::factory()->admin()->create();
    TwoFactorCredential::create([
        'user_id' => $withTwoFactor->id,
        'secret' => app(TwoFactorAuthenticationService::class)->generateSecret(),
        'confirmed_at' => now(),
    ]);

    $this->actingAs($withoutTwoFactor, 'admin')->get('/admin')
        ->assertSee('Two-factor authentication is not set up');

    $this->actingAs($withTwoFactor, 'admin')->get('/admin')
        ->assertDontSee('Two-factor authentication is not set up');
});

afterEach(function () {
    TwoFactorSession::clear();
});
