# Progress

**Current phase**: Phase 5 complete. Starting Phase 6 (final report).

## Phase 5 (full retest from a fresh DB)
- `php artisan migrate:fresh` + full seed chain (`DatabaseSeeder` + `DemoCatalogSeeder` + `AuditSeeder`), `npm run build` (production assets, no Vite dev server), full `php artisan test` (1165/1165) + `vendor/bin/pint --test` both clean.
- Full Playwright desktop E2E suite re-run against the fresh DB + production build: **127/127 passed**. Mobile-web project also run; 124/127 passed, the 3 failures are a known, already-documented non-idempotency limitation of two of my own E2E specs (`B-vendor-onboarding.spec.js`'s approval/password-reset tests and `F-after-order.spec.js`'s cancel test mutate shared one-time dev-DB state, so a second project re-running them against the same already-mutated DB in the same pass fails) — not an application bug, confirmed by desktop's own clean pass having exercised the identical flows correctly moments earlier.
- Captured a full "after" screenshot gallery (257 screenshots + console/network logs) in `audit/screenshots/after/` (gitignored, local only) via `AUDIT_SCREENSHOT_PHASE=after`, covering every page/flow from the "before" gallery plus the new admin 2FA pages.
- **Found and fixed one more bug while scanning the after-run's console logs for anything not caught by HTTP-status assertions**: BUG-008 (Leaflet loaded from cdnjs on the admin Live Location Tracking page — same anti-pattern as BUG-003, now bundled via Vite instead). Also hardened `G-admin-pages.spec.js` to fail on any unexpected console error going forward, not just a bad HTTP status.
- Cross-role journey: effectively covered by the full E2E run itself — customer, vendor, admin, and all three Staff-preset roles are each exercised across their full set of pages/flows in a single pass against the same fresh database.

## Phase 4 progress (fixing) — all confirmed bugs FIXED
- **BUG-002** (admin 2FA, Medium): FIXED, commit `5780491`. Off by default, admin login now goes through a custom `/admin/login` controller mirroring the vendor panel's existing pattern, reusing the shared TOTP challenge/service. New Filament page under Settings to enable/disable, dashboard reminder widget for anyone without it.
- **BUG-007** (new-vendor earnings-page crash, High): FIXED, commit `b31c32b`. Found via the full vendor-onboarding E2E test — a brand-new vendor's first visit to `/vendor/earnings` (web) or `GET /api/v1/vendor/earnings` (mobile) 500'd because `VendorWallet::firstOrCreate()` doesn't re-fetch a freshly-inserted row, leaving balance columns unset in memory even though the DB row itself was correct.
- **BUG-006** (N+1 on storefront listings, Medium): FIXED, commit `babaa59`. Missing eager loads/aggregates in `FiltersProducts`, plus an independent second N+1 source found while verifying (`PriceDisplay::baseCurrency()` re-querying on every `@price()` call) — both fixed. Shop page query count is now flat regardless of catalog size.
- **BUG-001** (Pint style in a test file, Low): FIXED, commit `4d8fae0`. `vendor/bin/pint --test` passes clean across the whole repo.
- Also fixed in the course of this work: a test-fragility bug in my own `F-after-order.spec.js` (hardcoded order UUIDs that change on every reseed), commit `3953e7f`.
- Full `php artisan test` (1165 tests) and `vendor/bin/pint --test` both pass clean as of commit `4d8fae0`. Next: Phase 5 (full retest from a fresh DB + after-screenshots + production build + cross-role journey).

**Branch**: `audit/full-repair`.

## Environment (local, test-only — see .env, not committed)
- `DB_CONNECTION=sqlite`, file at `database/database.sqlite` (gitignored). No MySQL/Redis server exists in this sandbox; `SESSION_DRIVER`/`CACHE_STORE` switched to `file`, `MAIL_MAILER=log` (captured in `storage/logs/laravel.log`, never sent anywhere real). `QUEUE_CONNECTION=sync` unchanged (already local-safe). Original mysql/redis/smtp block preserved, commented, in `.env` for an eventual production-parity run.
- `php artisan serve --host=127.0.0.1 --port=8000` running in the background (not a committed change — just a local process).
- Frontend assets: `npm run build` succeeds and is wired up for real (see BUG-003 fix, commit `7d84805`) — storefront now actually uses the compiled Vite/Tailwind4 CSS instead of a CDN script.
- `vite.config.js` has one **local-only, uncommitted** change: the `bunny()` font-self-hosting plugin is commented out, because `fonts.bunny.net` is blocked by this sandbox's network policy (BUG-004, Low, environment-only). **Do not commit this file in its current state.**
- Playwright installed (`@playwright/test`), config at `playwright.config.js`, specs under `audit/e2e/`, two projects: `desktop` (1440×900) and `mobile-web` (390×844, storefront only — see mobile note below). Screenshots + console/network logs land in `audit/screenshots/before/` (Phase 3) and will land in `audit/screenshots/after/` (Phase 5). That folder, `audit/e2e-report/`, and `test-results/` are gitignored (generated output).
- **Mobile app**: no Android/iOS emulator, device, or SDK exists in this sandbox (confirmed — no `adb`/`emulator` binary, no SDK directory, despite `java`/`gradle` being present). Mobile **screens are BLOCKED for visual/interaction testing** for that reason. Mobile's behavior is instead verified through the API endpoints each screen calls (`routes/api.php`), via the existing Pest API test suite plus direct checks against the local server — noted per-flow in `03-TEST-MATRIX.md`.

## Done
- **Phase 1**: `01-STACK.md`, `02-INVENTORY.md` written from real code.
- **Phase 2**: fresh sqlite DB migrated (142 migrations, clean); `DatabaseSeeder` (required seeders + `admin@onemarket247.test`/`password`) + `DemoCatalogSeeder` (25 categories/brands, 5 vendors/stores, 25 products, 7 orders — picsum.photos image fetch is proxy-blocked here but degrades gracefully, confirmed via a local fallback placeholder image path) + new `AuditSeeder` (accounts/products/orders below) all run successfully. `storage:link` done. Playwright harness built and smoke-tested (6/6 passing, screenshots+logs captured end to end).
- **BUG-002** (admin 2FA) scope confirmed by user: build it, off by default, with a dashboard reminder. Queued for Phase 4.
- **BUG-003** (storefront ran on the unsupported Tailwind CDN script) found and fixed during Phase 2 setup — pulled forward from Phase 4 because this sandbox's network policy blocks `cdn.tailwindcss.com`/`cdnjs.cloudflare.com`, which made it impossible to visually test the storefront at all otherwise. Fixed for real (not a local hack): `@vite` now wired into all 5 affected layouts, brand theme ported to `resources/css/app.css`, regression test added, full suite still green (1141/1141), Pint clean. Committed (`7d84805`).
- **BUG-004** (bunny.net font plugin blocked) — logged, worked around locally only, not committed.

## Test accounts (AuditSeeder — all passwords are literally `password`, test-only, local DB only)
| Email | Role | Notes |
|---|---|---|
| `admin@onemarket247.test` | Super Admin | created by `DatabaseSeeder`, password `password` |
| `audit.staff.catalog-staff@onemarket247.test` | Admin / Catalog Staff | |
| `audit.staff.support-staff@onemarket247.test` | Admin / Support Staff | |
| `audit.staff.finance-staff@onemarket247.test` | Admin / Finance Staff | |
| `audit.customer@onemarket247.test` | Customer, verified | primary customer for cross-role journey |
| `audit.unverified@onemarket247.test` | Customer, unverified email | |
| `audit.vendor.approved@onemarket247.test` | Vendor Owner, Approved | has store "Audit Approved Store", all the test products below |
| `audit.vendor.second@onemarket247.test` | Vendor Owner, Approved | "Audit Second Store" — cross-vendor isolation tests |
| `audit.vendor.pending@onemarket247.test` | Vendor Owner, Pending | no store yet (realistic pre-approval state) |
| `audit.vendor.rejected@onemarket247.test` | Vendor Owner, Rejected | no store |
| `audit.vendor.suspended@onemarket247.test` | Vendor Owner, Suspended | has a store (was approved, then suspended) |
| (5 more vendor accounts from `DemoCatalogSeeder`) | Vendor Owner, Approved | random passwords, not test-login-ready unless reset |

## Test products (on "Audit Approved Store")
Audit Zero Stock Product (0 on hand), Audit Low Stock Product (2 on hand), Audit Variable Product (Size/Color) (1 variation, 15 on hand), Audit In Stock Product (100 on hand), Audit Draft Product, Audit Pending-Approval Product, Audit Rejected Product.

## Test orders
One order per `OrderStatus` case (16 total) under `audit.customer@onemarket247.test` / "Audit Approved Store", named `AUDIT-<STATUS>`, with a matching `VendorOrder`/`Payment`/(`Shipment` where applicable) status. Plus 7 demo orders from `DemoCatalogSeeder`.

## Open questions collected (see bottom of 01-STACK.md) — still open
1. Paystack test-mode keys / Google+Facebook OAuth app credentials — not provided yet. Will mock/BLOCK those specific steps in Phase 3 and say so.
2. Mobile app always hits `PRODUCTION_API_URL` for bootstrap — moot for now since there's no emulator to run it on anyway; mobile is being tested at the API layer only.
3. ~~Admin 2FA~~ — **answered**: build it, off by default, with a dashboard reminder (BUG-002).

## Phase 3 progress (baseline testing)
- `php artisan serve` running with `PHP_CLI_SERVER_WORKERS=4` (needed — the single-threaded default couldn't keep up with Livewire's multi-request login flow under test load and caused flaky/slow logins; not an app bug, a local dev-server concurrency setting).
- Playwright harness is solid: `audit/e2e/auth.setup.js` logs in once per role (customer, vendor, admin, 3 staff presets) and caches `storageState` (skips re-login on rerun — delete `audit/e2e/.auth/` to force fresh logins after reseeding). `helpers.js` aborts requests to hosts this sandbox blocks (cdnjs.cloudflare.com, fonts.bunny.net, picsum.photos, ui-avatars.com) so page loads stay fast.
- **Done and PASS**: all 29 guest page types ×2 viewports (`A-guest-pages.spec.js`), all 55 admin pages ×2 viewports as Super Admin (`G-admin-pages.spec.js`), all 14 vendor panel pages ×2 viewports (`C-vendor-pages.spec.js`), admin Staff permission boundaries verified both via real browser session and an HTTP feature test (`AdminStaffPermissionBoundaryTest.php`) — see `03-TEST-MATRIX.md` for detail. ~190 page-checks total passing, screenshots+console/network logs captured for all of them.
- **Not yet done**: authenticated customer account pages, all flow-level testing (registration, vendor onboarding wizard, cart/checkout, after-order, cross-role journey), security category J beyond the admin boundary (ID-swapping, tampering, rate limits, uploads), performance/quality pass K.
- Mobile: confirmed BLOCKED for visual testing (no emulator), noted in test matrix.

## Next exact step
Continue Phase 3: authenticated customer account pages next, then flow-level testing per `02-INVENTORY.md`'s remaining A–K categories, filling in `03-TEST-MATRIX.md` and logging new bugs into `04-BUGS.md` as `BUG-005` onward.
