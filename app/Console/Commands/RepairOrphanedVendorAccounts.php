<?php

namespace App\Console\Commands;

use App\Enums\UserType;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorApplication;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;

/**
 * Repair for accounts left behind by a deletion that bypassed the app's own
 * cascade logic — most commonly a direct database delete (e.g. via
 * phpMyAdmin) of a `vendors` row instead of using the admin dashboard's
 * "Force Delete" action. Only Force Delete (Vendor::forceDeleting()) and the
 * vendor_applications.vendor_id foreign key (nullOnDelete) know how to clean
 * up after a vendor is permanently removed; a raw SQL delete — especially
 * one run with foreign key checks disabled, which phpMyAdmin offers as a way
 * past an FK error — skips both, leaving:
 *
 *  - a "ghost" users row (no Vendor at all, even trashed) that permanently
 *    blocks that email/phone from being used again (see
 *    VendorApplicationRequest's unique:users,email rule, which has no
 *    exemption for this case), and/or
 *  - a vendor_applications row whose vendor_id still points at a vendor that
 *    no longer exists, which VendorApplicationRequest::uniqueLiveApplicationEmail()
 *    treats as "approved with a live vendor" and blocks re-registration on.
 *
 * Safe to re-run. Defaults to a dry run; pass --force to actually change
 * anything. --email scopes it to one address when you already know which
 * account is stuck, instead of scanning every vendor-owner account.
 */
class RepairOrphanedVendorAccounts extends Command
{
    protected $signature = 'vendors:repair-orphaned-accounts {--email=} {--force}';

    protected $description = 'Find (and, with --force, fix) vendor-owner accounts and vendor applications left inconsistent by a vendor deletion that bypassed the app';

    public function handle(): int
    {
        $force = (bool) $this->option('force');
        $email = $this->option('email');

        $ghostUsers = User::query()
            ->where('user_type', UserType::VendorOwner)
            ->when($email, fn ($query) => $query->where('email', $email))
            ->whereDoesntHave('vendor')
            ->get()
            ->filter(fn (User $user) => ! Vendor::withTrashed()->where('user_id', $user->id)->exists());

        $staleApplications = VendorApplication::query()
            ->whereNotNull('vendor_id')
            ->when($email, fn ($query) => $query->where('email', $email))
            ->get()
            ->filter(fn (VendorApplication $application) => ! Vendor::withTrashed()->whereKey($application->vendor_id)->exists());

        if ($ghostUsers->isEmpty() && $staleApplications->isEmpty()) {
            $this->info($email
                ? "No orphaned vendor account or application found for {$email}."
                : 'No orphaned vendor accounts or applications found.');

            return self::SUCCESS;
        }

        foreach ($ghostUsers as $user) {
            $this->line("- Ghost user account: {$user->email} (id {$user->id}) has no vendor record at all, even trashed — this is what's blocking re-registration with this email.");

            if ($force) {
                try {
                    $user->delete();
                    $this->line('  deleted.');
                } catch (QueryException $e) {
                    $this->error("  could not delete — this account is still referenced elsewhere (e.g. an order placed as a customer under the same login): {$e->getMessage()}");
                }
            }
        }

        foreach ($staleApplications as $application) {
            $this->line("- Stale application: {$application->email} (application id {$application->id}) points at vendor_id {$application->vendor_id}, which no longer exists.");

            if ($force) {
                $application->update(['vendor_id' => null]);
                $this->line('  vendor_id cleared.');
            }
        }

        if (! $force) {
            $this->warn('Dry run only — re-run with --force to apply these changes.');
        } else {
            $this->info('Done.');
        }

        return self::SUCCESS;
    }
}
