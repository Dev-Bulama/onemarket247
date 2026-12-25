<?php

namespace App\Filament\Auth;

use Filament\Auth\Pages\Login;

/**
 * The admin panel authenticates through /admin/login (App\Http\Controllers\Admin\AuthenticatedSessionController
 * — 2FA-aware, see BUG-002), not Filament's own Livewire login form.
 * Filament's Authenticate middleware still requires a registered
 * "auth.login" route to compute a redirect target for guests (its own
 * hasLogin()/getLoginUrl() plumbing runs before any app-level middleware
 * gets a chance to intervene), so this page exists purely to satisfy that
 * internal requirement and immediately hands off to the real login page —
 * no one is meant to see it render. Mirrors App\Filament\Vendor\Auth\PanelLoginRedirect.
 */
class PanelLoginRedirect extends Login
{
    public function mount(): void
    {
        $this->redirect(route('admin.login'));
    }
}
