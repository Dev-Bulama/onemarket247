<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum VendorStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Pending = 'pending';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Suspended = 'suspended';
    case Deactivated = 'deactivated';
    case Banned = 'banned';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Pending',
            self::UnderReview => 'Under Review',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Suspended => 'Suspended',
            self::Deactivated => 'Deactivated',
            self::Banned => 'Banned',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Pending, self::UnderReview => 'warning',
            self::Approved => 'success',
            self::Rejected, self::Suspended, self::Deactivated, self::Banned => 'danger',
        };
    }

    /**
     * Whether a vendor in this status may authenticate into the vendor
     * dashboard/API at all (see docs/architecture/07-vendor-dashboard.md §3).
     */
    public function allowsDashboardAccess(): bool
    {
        return $this === self::Approved;
    }

    /**
     * Shown on the vendor login form when this status blocks dashboard
     * access, so a real (already-provisioned) vendor gets a specific reason
     * instead of a generic "can't access right now" — see
     * AuthenticatedSessionController::store().
     */
    public function loginDeniedMessage(): string
    {
        return match ($this) {
            self::Draft, self::Pending, self::UnderReview => "Your vendor application is still under review. We'll email you once a decision has been made.",
            self::Rejected => 'Your vendor application was not approved. Contact support for more information.',
            self::Suspended => 'Your vendor account has been suspended. Contact support for assistance.',
            self::Deactivated => 'Your vendor account has been deactivated. Contact support to reactivate it.',
            self::Banned => 'Your vendor account has been banned from the platform.',
            // Approved implies allowsDashboardAccess() === true, so this
            // branch should be unreachable in correct operation — it only
            // ever surfaces if something else (not this enum) wrongly denied
            // access. Worded distinctly from User::vendorLoginDeniedMessage()'s
            // "no vendor account" fallback so the two are never confused.
            self::Approved => 'Your vendor account is approved, but access was unexpectedly denied. This is a system error — contact support with your account email so we can investigate.',
        };
    }
}
