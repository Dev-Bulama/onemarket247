<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\TwoFactorAuthentication;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/**
 * BUG-002: a nudge for an admin who hasn't turned on 2FA yet — not a
 * requirement, just a reminder (the user's decision was off-by-default,
 * opt-in per admin).
 */
class TwoFactorReminderWidget extends Widget
{
    protected string $view = 'filament.widgets.two-factor-reminder';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -10;

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return ! (Auth::guard('admin')->user()?->hasTwoFactorEnabled() ?? true);
    }

    public function getTwoFactorUrl(): string
    {
        return TwoFactorAuthentication::getUrl();
    }
}
