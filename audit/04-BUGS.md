# 04 — Bug Register

Severity: Critical / High / Medium / Low. Status: FAIL (found) / FIXED (repaired + retested) / BLOCKED / NOT BUILT.

## BUG-001
- **Title**: Pint style failure in `tests/Feature/Api/V1/CheckoutOrdersPaymentsTest.php`
- **Severity**: Low
- **Role/page**: N/A (test code, not application code)
- **Steps to reproduce**: `vendor/bin/pint --test`
- **Expected**: Clean pass
- **Actual**: `fully_qualified_strict_types`, `no_unused_imports`, `ordered_imports` fixers needed
- **Evidence**: Phase 1 health-check fork output (`01-STACK.md` Health section)
- **Root cause**: a leftover unused `Payment` import, a fully-qualified class name instead of a `use` import, and import ordering.
- **Status**: FIXED (`vendor/bin/pint tests/Feature/Api/V1/CheckoutOrdersPaymentsTest.php`). `vendor/bin/pint --test` now passes clean across the whole repo; the test itself still passes (7/7).

## BUG-002
- **Title**: Admin panel has no 2FA challenge step (vendor panel has one)
- **Severity**: Medium (confirmed gap, user decision: build it)
- **Role/page**: Admin login (`/admin/login`)
- **User's decision (2026-12-25)**: Add admin 2FA, matching the vendor panel's TOTP flow. **Off by default** per admin — each admin opts in themselves, not forced. Add a dashboard reminder/nudge for an admin who hasn't set it up yet.
- **Acceptance criteria**:
  1. An admin account with 2FA disabled logs in exactly as today (no behavior change, no challenge step).
  2. An admin can enable 2FA for their own account (reuse the existing TOTP infrastructure shared with the vendor panel — `TwoFactorAuthenticationService`, `two_factor_credentials` table — rather than building a second one).
  3. Once enabled, the admin login path stashes pending auth and redirects to a TOTP challenge, mirroring `App\Http\Controllers\Vendor\AuthenticatedSessionController`'s pattern, before a real session is granted.
  4. An admin dashboard reminder/banner appears for any admin whose 2FA is not yet enabled, prompting setup, dismissable or at least not blocking normal use.
- **Status**: FIXED, commit `5780491`. All 4 acceptance criteria verified via `tests/Feature/Filament/AdminTwoFactorAuthenticationTest.php` (5/5 passing) plus a real browser screenshot of both the dashboard reminder and the setup page.

## BUG-003
- **Title**: Storefront runs on the Tailwind CDN script in production, not the project's own Vite build
- **Severity**: High
- **Role/page**: Every storefront page (`layouts/app.blade.php`, `layouts/storefront.blade.php`, `layouts/guest.blade.php`, `agent/onboarding/register.blade.php`, `vendor/onboarding/register.blade.php`)
- **Steps to reproduce**: `curl http://127.0.0.1:8000/` (or any storefront page) and inspect `<head>` — found `<script src="https://cdn.tailwindcss.com"></script>` with an inline `tailwind.config = {...}` object defining the brand palette, duplicated identically across all 5 layout files, plus separate `<link>` tags to `fonts.googleapis.com` and `cdnjs.cloudflare.com` (Font Awesome). Meanwhile `vite.config.js` + `resources/css/app.css` (Tailwind 4 via `@import 'tailwindcss'`) is a fully-working, separately-configured pipeline (`npm run build` succeeds, producing `public/build/assets/app-*.css`) that **no Blade view actually references** — no `@vite(...)` directive found anywhere in `resources/views/`. `resources/css/app.css` is still the untouched Laravel starter-kit stub (default `Instrument Sans` font, no brand colors) — confirming the custom design was built entirely around the CDN/inline-config approach and the Vite pipeline was never adopted.
- **Expected**: Storefront CSS/fonts/icons are compiled and served as versioned static assets via the app's own Vite build (already present and working), not fetched from 3 external CDNs with in-browser JIT compilation on every request.
- **Actual**: Tailwind's own docs explicitly say the `cdn.tailwindcss.com` script "should not be used in production" (no purging, ships the full JIT compiler to the browser, console warning visible in any user's devtools). Every storefront page load depends on `cdn.tailwindcss.com`, `fonts.googleapis.com`, and `cdnjs.cloudflare.com` being reachable and fast; an outage or slowdown on any of the three visibly breaks or delays every page. The brand color/font config is hand-duplicated in 5 separate files — a change to one is easy to miss in the other four.
- **Root cause**: the Vite+Tailwind4 scaffold was set up (likely from the Laravel starter kit) but the storefront's actual visual design was built directly with the CDN script and never migrated over.
- **Fix**: moved the inline `tailwind.config` brand palette into `resources/css/app.css`'s `@theme` block (Tailwind 4 syntax), replaced the 5 duplicated CDN `<script>`/`<link>` blocks with `@vite(['resources/css/app.css', 'resources/js/app.js'])`.
- **Status**: FIXED, commit `7d84805` (Phase 2, before Phase 3's baseline was captured — see `PROGRESS.md`). Confirmed via `npm run build` producing `public/build/assets/app-*.css` and every storefront page screenshot showing the compiled styles with no CDN requests.

## BUG-004
- **Title**: `vite.config.js`'s `bunny()` font self-hosting plugin fails the production build in this sandbox
- **Severity**: Low (environment-only — see note)
- **Steps to reproduce**: `npm run build` → fails with `fetch failed` / `getaddrinfo ENOTFOUND fonts.bunny.net`, confirmed via the agent-proxy's own diagnostic line to be an explicit policy block (`fonts.bunny.net:443 — connect_rejected, HTTP 403`), not a real bug.
- **Status**: Worked around **locally only, not committed** — `fonts: [bunny(...)]` temporarily commented out in `vite.config.js` with a clear inline note, so `npm run build` succeeds for this engagement's local testing. **Must be reverted before this file is ever committed** (tracked here so it isn't forgotten). Given BUG-003 above, this plugin is not even reachable from the real storefront today, so this is moot until BUG-003 is fixed in Phase 4 — at that point, confirm whether `fonts.bunny.net` is reachable in the real deployment target before relying on it there.

## BUG-006
- **Title**: N+1 queries on every storefront product listing page (shop, category, brand, collection, search, store)
- **Severity**: Medium (no functional breakage today, but scales badly — confirmed query count grows ~linearly with product count, will visibly slow the single most-visited page type as the catalog grows)
- **Role/page**: Any guest/customer product listing — `FiltersProducts` trait (`app/Http/Controllers/Storefront/Concerns/FiltersProducts.php`) is shared by shop, category, brand, collection, search, and store pages per its own doc comment.
- **Steps to reproduce**: `tests/Feature/Performance/ListingPageQueryCountTest.php` (`shop page query count does not scale with product count`, currently skipped — see below). Seed 5 products, hit `/shop`, count queries (54). Seed 30 more (35 total), hit `/shop` again (168 queries) — roughly +3.8 queries per extra product.
- **Expected**: Query count for a paginated (24/page) listing should stay roughly flat regardless of total catalog size.
- **Actual**: `filteredProducts()` only eager-loads `['brand', 'media']`, but `resources/views/storefront/partials/product-card.blade.php` (used by every listing page) also calls, per product: `$product->vendor?->store?->city?->name` (3 un-eager-loaded relations), `$product->averageRating()` (runs `approvedReviews()->avg('rating')` as a fresh query, not an eager-loaded aggregate), and `$product->approved_reviews_count ?? $product->approvedReviews()->count()` (another fresh query when the attribute isn't set, which it never is here).
- **Root cause**: the eager-load list in the shared filtering trait was never updated to match what the shared product-card partial actually touches.
- **Fix**: added `vendor.store.city` and `translations.language` to the `with([...])` list, plus `withCount('approvedReviews')`/`withAvg('approvedReviews', 'rating')` to the query; `Product::averageRating()` and `translationFor()` now prefer the eager-loaded/aggregated data when present. A second, independent source of the same scaling was also found and fixed while verifying this one: `App\Support\PriceDisplay::baseCurrency()` (used by every `@price()` call, i.e. every product card) re-queried the default currency row from scratch on every single call — memoized per request/test now, the same way the class already memoizes the display currency.
- **Status**: FIXED. `tests/Feature/Performance/ListingPageQueryCountTest.php`'s shop-page test is unskipped and passing: 28 queries for 5 products, 27 for 35 — fully flat.

## BUG-007
- **Title**: A brand-new vendor's first visit to their own Earnings page (web and mobile) crashes
- **Severity**: High (crashes a core vendor page entirely, hits every vendor the moment they're approved — discovered via the real end-to-end vendor onboarding E2E test)
- **Role/page**: Vendor panel `/vendor/earnings`, mobile API `GET /api/v1/vendor/earnings`
- **Steps to reproduce**: Approve a brand-new vendor application (or any vendor who has never had a `VendorWallet` row created), visit `/vendor/earnings` as them.
- **Expected**: Earnings page loads showing ₦0.00 across all four balance stats.
- **Actual**: `500` — `App\Support\PriceDisplay::format(): Argument #1 ($minorAmount) must be of type int, null given`.
- **Root cause**: `Earnings::getWallet()` and `Api\V1\Vendor\EarningsController::summary()` both call `VendorWallet::firstOrCreate(['vendor_id' => $id])` with no other attributes. The `vendor_wallets` migration does default the four balance columns to `0` at the database level, but Eloquent's `firstOrCreate()` does not re-fetch the row after inserting a new one — so the in-memory model returned in that same request has those columns simply unset (not even `0`), even though the row that just landed in the database is correct. The very next request for the same wallet would read it fresh and be fine; it's only the first-ever creation that's affected. The money-moving code path (`LocksVendorWallet`/`LocksAgentWallet`, used by actual balance-crediting actions) was already safe, because it re-queries with `lockForUpdate()->firstOrFail()` right after — this bug was confined to the two read-only display paths.
- **Fix**: pass the four balance columns as explicit defaults in `firstOrCreate()`'s second argument in both places, so the in-memory model always has them regardless of whether Eloquent re-fetches.
- **Status**: FIXED. Regression test: `tests/Feature/Vendor/EarningsWalletTest.php`.

## BUG-008
- **Title**: Live Location Tracking admin page loads Leaflet/leaflet.markercluster from cdnjs instead of being bundled
- **Severity**: Low (same anti-pattern as BUG-003, found while capturing Phase 5's after-screenshots — `pageerror: L is not defined` on this page's screenshot log)
- **Role/page**: Admin panel `/admin/live-location-tracking`
- **Actual**: `resources/views/filament/pages/live-location-tracking.blade.php` loaded Leaflet 1.9.4 and leaflet.markercluster 1.5.3 via `<script src="https://cdnjs...">` tags, same as the already-fixed Tailwind-CDN issue (BUG-003) — works fine when cdnjs is reachable, but is an unnecessary third-party dependency for a core admin feature (no SRI pinning, breaks entirely if cdnjs is down or blocked, as it is in this sandbox).
- **Fix**: added `leaflet`/`leaflet.markercluster` as npm dependencies, bundled via a new Vite entry (`resources/js/leaflet-admin.js`), loaded with `@vite()` instead of the CDN tags. Two bundler-specific gotchas along the way: Leaflet's ESM build has no default export (only named ones), so `import * as LeafletNS from 'leaflet'` is required, not `import L from 'leaflet'`; and leaflet.markercluster v2's ESM build dropped the old UMD-era side effect of attaching itself onto a global `L`, so `MarkerClusterGroup` is attached by hand onto a plain mutable copy of the Leaflet namespace (ES namespace objects are read-only) to keep the page's existing inline script (`L.markerClusterGroup()`) unchanged.
- **Status**: FIXED. Verified via a real headless-browser screenshot: map, zoom controls, and the live "N sharing location" counter all render with no console errors (only the expected OpenStreetMap tile-server network errors, blocked by this sandbox's own policy — the identical, already-documented category as BUG-003/BUG-004, not a code issue).

## Phase 3 findings — investigated, confirmed safe (no bug, kept as regression tests)
- **Admin Staff permission boundaries** (was the ~27/47-unverified item above): confirmed via both a real browser session and an HTTP feature test that narrow Staff presets (Catalog/Support/Finance) are correctly blocked from sensitive resources outside their permission set and correctly allowed into ones within it. The other ~27 resources turned out to be gated via a shared `GatedByPermission` trait, invisible to a per-file grep — not actually unchecked. See `tests/Feature/Filament/AdminStaffPermissionBoundaryTest.php`.
- **Address IDOR** (web `Account\AddressController::update()` and mobile `Api\V1\AddressController::update()`): neither calls `Gate::authorize()` directly, which looked like a missing ownership check — but `AddressRequest::authorize()` is the real gate and correctly blocks a cross-customer update. See `tests/Feature/Security/AddressIdorTest.php`.
- **Cross-vendor order access**: a vendor hitting another vendor's `vendor-orders/{id}` Filament page gets a 404 (scoped query), not even a 403 — stronger protection than a bare policy check. See `tests/Feature/Security/VendorOrderIdorTest.php`.
- **Checkout/payment**: card payments are deliberately not exposed yet ("Card payments aren't available yet — please pay by bank transfer for now"), with direct bank transfer as the only, fully-working path end-to-end (cart → checkout → order placed → bank transfer instructions shown). This resolves the Phase 1 "Paystack test keys" open question — there was nothing to mock; the real path doesn't touch Paystack at all right now.

## Candidates noted in Phase 1, not yet confirmed as bugs (will become BUG-### once reproduced in Phase 3)
- Social login's email lookup isn't scoped to `user_type=customer` — pending user decision on whether this is acceptable.
- `composer audit`: 145 advisories (1 critical, transitive `phpseclib`) — recommend a plain `composer update` within existing constraints early in Phase 4, to be verified it doesn't break anything, not logged as an individual bug per advisory.
- `npm audit` (mobile): 36 vulnerabilities, all in RN CLI build-tooling dev-dependencies, not shipped in the app bundle — low priority.
- Missing `bcmath`/`imagick` PHP extensions in this sandbox vs. documented requirements — `brick/money` silently falls back to native arithmetic. Will fix by installing the extension in Phase 2, not logging as an app bug (sandbox/environment issue, not a code defect).
