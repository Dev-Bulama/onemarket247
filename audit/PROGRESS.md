# Progress

**Current phase**: Phase 1 complete, posting summary, starting Phase 2.

**Branch**: `audit/full-repair` (created off `claude/onemarket247-fullstack-eu3o8j`, which itself was ahead of whatever this repo's actual default branch is — this sandbox's git remote only exposes the one working branch).

## Done
- Phase 1: `01-STACK.md` and `02-INVENTORY.md` written and verified against real files (not docs/README). See those files for everything found.
- Confirmed `.env` in this sandbox is local-only (APP_ENV=local, all hosts 127.0.0.1, no real payment/OAuth keys set) — safe to run against.
- Confirmed no MySQL server or Redis server is actually running in this sandbox (binaries/extensions present, services not started).

## Open questions collected (see bottom of 01-STACK.md)
1. Paystack test-mode keys / Google+Facebook OAuth app credentials — do you have any to provide, or should Phase 3 mock these and say so?
2. Mobile app's bootstrap call always hits `PRODUCTION_API_URL` even in dev — OK to patch this locally (never committed) for testing against our local backend?
3. Admin panel has no confirmed 2FA challenge step (vendor panel does) — intentional, or a gap to fix?

## Next exact step
Phase 2: decide DB backend for the live local instance (sqlite — officially sanctioned in this repo's own docs for local smoke-testing, since no MySQL server exists in this sandbox — vs. installing a real MySQL server for closer production parity), get `php artisan serve` + Vite running, start a local Redis (or swap session/cache to file/array for local testing), install Playwright, seed realistic data + all required test accounts, confirm mobile can point at the local backend.

## Test accounts (filled in as Phase 2 creates them)
(none yet)
