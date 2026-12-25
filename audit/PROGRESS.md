# Progress

**Current phase**: Phase 2 complete. Starting Phase 3 (baseline testing).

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

## Next exact step
Phase 3: baseline-test everything per `02-INVENTORY.md`'s A–K flow categories, using the accounts/data above, against `http://127.0.0.1:8000`. Start with desktop+mobile-web screenshots of every page, then work through each flow category, filling in `03-TEST-MATRIX.md` and logging new bugs into `04-BUGS.md` as `BUG-005` onward. Priority sub-items: the ~27 unverified admin Filament resource permission checks (test each Staff preset by direct URL), and confirming email-verification-not-required-for-cart/checkout behaves as documented (intentional, not a bug).
