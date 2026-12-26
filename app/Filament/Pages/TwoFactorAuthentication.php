<?php

namespace App\Filament\Pages;

use App\Models\TwoFactorCredential;
use App\Services\Auth\TwoFactorAuthenticationService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * BUG-002: the vendor panel already has a 2FA *login challenge* (see
 * TwoFactorChallengeController, which is guard-agnostic), but nothing in
 * the admin panel let an admin actually turn it on — this is that page.
 * Off by default per-admin, matching the user's decision (2026-12-25):
 * each admin opts in for themselves, it is never forced.
 */
class TwoFactorAuthentication extends Page
{
    protected string $view = 'filament.pages.two-factor-authentication';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?string $navigationLabel = 'Two-Factor Authentication';

    public ?string $qrCodeSvg = null;

    public ?string $secret = null;

    public string $code = '';

    public string $password = '';

    /** @var list<string>|null */
    public ?array $recoveryCodes = null;

    public function mount(): void
    {
        $credential = $this->credential();

        if ($credential && $credential->isConfirmed()) {
            return;
        }

        $credential ??= TwoFactorCredential::create([
            'user_id' => Auth::guard('admin')->id(),
            'secret' => app(TwoFactorAuthenticationService::class)->generateSecret(),
        ]);

        $this->secret = $credential->secret;
        $this->qrCodeSvg = app(TwoFactorAuthenticationService::class)->qrCodeSvg(Auth::guard('admin')->user(), $credential->secret);
    }

    public function isEnabled(): bool
    {
        return (bool) $this->credential()?->isConfirmed();
    }

    public function confirm(): void
    {
        $credential = $this->credential();
        $service = app(TwoFactorAuthenticationService::class);

        if (! $credential || ! $service->verify($credential->secret, $this->code)) {
            throw ValidationException::withMessages(['code' => 'That code is invalid or has expired.']);
        }

        $recoveryCodes = $service->generateRecoveryCodes();

        $credential->update([
            'confirmed_at' => now(),
            'recovery_codes' => $recoveryCodes,
        ]);

        $this->code = '';
        $this->recoveryCodes = $recoveryCodes;

        Notification::make()->title('Two-factor authentication enabled')->success()->send();
    }

    public function disable(): void
    {
        if (! Auth::guard('admin')->validate([
            'email' => Auth::guard('admin')->user()->email,
            'password' => $this->password,
        ])) {
            throw ValidationException::withMessages(['password' => 'That password is incorrect.']);
        }

        $this->credential()?->delete();
        $this->password = '';

        Notification::make()->title('Two-factor authentication disabled')->success()->send();

        $this->redirect(static::getUrl());
    }

    private function credential(): ?TwoFactorCredential
    {
        return Auth::guard('admin')->user()?->twoFactorCredential()->first();
    }
}
