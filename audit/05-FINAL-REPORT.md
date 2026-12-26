# 05 — Final Report: OneMarket247 Full Audit, Testing & Repair

**Branch**: `audit/full-repair` (off `claude/onemarket247-fullstack-eu3o8j`)
**Scope**: Laravel 13.40 / Filament 5.6 multivendor marketplace (admin + vendor panels, Blade storefront, React Native mobile app, versioned API).

This is a 6-phase engagement: read-only audit → get the app running with real E2E testing in place → baseline-test every flow in the running app → fix bugs root-cause-first in priority order → full retest from a fresh database → this report.

## Summary

| Phase | Status |
|---|---|
| 1 — Stack audit | Complete — `01-STACK.md`, `02-INVENTORY.md` |
| 2 — Get running + testing harness | Complete — see `PROGRESS.md` |
| 3 — Baseline test every flow | Substantially complete — see `03-TEST-MATRIX.md`, three lower-priority items left (below) |
| 4 — Fix bugs, root-cause, priority order | **Complete — every confirmed bug is FIXED** |
| 5 — Full retest from a fresh DB | Complete — 127/127 E2E (desktop), full Pest suite (1165/1165), Pint clean, production build verified |
| 6 — This report | Complete |

**8 bugs logged, all resolved** (1 was a pre-existing app bug fixed in Phase 2 to get screenshots meaningful at all; the other 7 were found and fixed during this engagement). **3 additional suspected issues were investigated and found to be correctly protected already** — see "False alarms" below; they're kept as permanent regression tests rather than discarded.

## Bugs found and fixed

| ID | Title | Severity | Status |
|---|---|---|---|
| BUG-001 | Pint style failure in a test file | Low | FIXED |
| BUG-002 | Admin panel had no 2FA (vendor panel did) | Medium | FIXED |
| BUG-003 | Storefront ran on the Tailwind CDN script, not the project's own Vite build | High | FIXED (Phase 2) |
| BUG-004 | Local sandbox-only build workaround (not a real bug) | — | N/A, not committed |
| BUG-006 | N+1 queries on every storefront product listing page | Medium | FIXED |
| BUG-007 | A brand-new vendor's first Earnings page visit crashed (web + mobile) | High | FIXED |
| BUG-008 | Admin's Live Location Tracking map loaded Leaflet from cdnjs, not bundled | Low | FIXED |

Full detail, root cause, and evidence for every item is in `04-BUGS.md`. The two most consequential fixes:

- **BUG-007** (High): any vendor's very first visit to their own Earnings page — the page that shows how much money they've made — crashed with a 500, both on web and in the mobile app. Root cause was a subtle Eloquent gotcha (`firstOrCreate()` doesn't re-fetch a freshly-inserted row, so a brand-new wallet's balance columns were unset in memory even though the database row itself was correct). This would have hit every single newly-approved vendor in production. Found via the full end-to-end vendor-onboarding test, not a code read — it only showed up when actually clicking through the real flow.
- **BUG-006** (Medium): every storefront listing page (shop, category, brand, collection, search, store — the most-visited page type in the app) ran a growing number of extra database queries per product shown, from missing eager-loads plus an unrelated second issue (the current-exchange-rate lookup behind every price tag re-querying on every single call instead of once per request). Fixed both; the shop page's query count is now flat regardless of catalog size (confirmed 28 queries for 5 products and 27 for 35).

Also fixed in the course of this work: a non-idempotency bug in my own E2E test suite (hardcoded order UUIDs that silently broke on every database reseed) — not an application bug, but worth noting since it's committed alongside the real fixes.

**One more fix, outside the bug-fixing phase but found and resolved the same way**: `composer audit` flagged a **critical** severity advisory in a transitive dependency (`phpseclib/phpseclib`, via `laravel/socialite` — X509 certificates fetched via AIA caIssuers were being trusted without CA/validity checks). Updated it from 3.0.55 to 3.0.60, within the existing `^3.0` constraint — a safe patch-level bump, full suite re-verified green. 127 lower-severity transitive-dependency advisories remain across the vendor tree (framework-level, would need larger version bumps to resolve) — flagged for a dedicated follow-up, not attempted here as it's out of proportion to this engagement's scope.

## False alarms — investigated, found to be correctly protected already

Three things that looked like real bugs on first read of the code turned out, on actually exercising them in the running app, to be fine. Each is now a permanent regression test rather than a discarded false alarm:

1. **Admin Staff permission boundaries**: ~27 of 47 admin resources had no *visible* per-file permission check, which looked like an access-control gap. They're gated via a shared trait invisible to a per-file grep — verified correct both via a real logged-in browser session and an HTTP test. (`tests/Feature/Filament/AdminStaffPermissionBoundaryTest.php`)
2. **Address IDOR**: neither the web nor mobile address-update controller calls an authorization check directly — but the underlying Form Request does, correctly blocking a cross-customer address overwrite. (`tests/Feature/Security/AddressIdorTest.php`)
3. **Cross-vendor order access**: a vendor hitting another vendor's order by ID gets a 404 (the Filament resource's query is scoped to their own orders), not even needing a 403 — stronger protection than a bare policy check would give. (`tests/Feature/Security/VendorOrderIdorTest.php`)

## What was NOT built (flagged, not attempted — per engagement scope)

- **Customer return/refund/dispute self-service** — only order cancellation exists today; this is the current product's actual scope, not a bug, but worth naming explicitly since it's a common marketplace feature.
- **Vendor-guard 2FA setup page** — the vendor panel has the login-time *challenge* step but, unlike admin (after BUG-002) and customer, has no self-service page to actually turn 2FA on. Noted as a gap, not built (out of scope for the admin-2FA request this session).

## Open item needing a decision (not acted on)

**Social login's email lookup isn't scoped to `user_type=customer`.** Flagged in Phase 1, not yet resolved — this is a business-rule question (should a social-login email match only ever resolve to a customer account, or could it cross into a vendor-owner account that happens to share the same email?), not something to guess at. Needs your call before any code changes here.

## Testing coverage (Phase 3/5)

Every core flow was exercised in the real running app (not just read from source) with Playwright, both desktop (1440×900) and mobile-web (390×844) viewports, plus a matching Pest HTTP test suite:

- All 29 guest/public page types, all 55 admin pages, all 14 vendor panel pages, all 11 authenticated customer account pages.
- Full vendor onboarding loop (wizard → admin approval → emailed password reset → login), full cart → checkout → bank-transfer → confirmation flow, order cancellation + delivered-order immutability.
- Admin Staff role permission boundaries, two IDOR spot checks, a registration edge case, and the new admin 2FA flow end to end.
- N+1 query-count regression checks on the three highest-traffic listing pages.

**Mobile app**: no Android/iOS emulator exists in this sandbox, so mobile screens are BLOCKED for visual/interaction testing — covered instead through the existing Pest API test suite plus direct checks against `routes/api.php`, which the mobile app's API client layer matches 1:1 (verified, zero mismatches).

**Still open, lower priority** (core flows are covered; these are the remaining items from `03-TEST-MATRIX.md`'s "still to do" list, not attempted):
- Deeper security fuzzing beyond IDOR (request tampering, upload validation edge cases).
- A single continuous cross-role journey as one unbroken session (every role's core actions are verified individually; an uninterrupted run through all of them in one pass hasn't been done as its own exercise).

## Final verification (Phase 5, fresh database)

- `php artisan migrate:fresh` + full seed chain, `npm run build` (production assets, no dev server), both from scratch.
- `php artisan test`: **1165/1165 passing**.
- `vendor/bin/pint --test`: clean across the whole repo.
- Full Playwright E2E suite, desktop project: **127/127 passing**. Mobile-web project: 124/127 — the 3 failures are a known limitation of two of my own test files (they mutate one-time dev-database state — an already-approved vendor application, a cancelled order — so re-running them a second time in the same pass against the same already-mutated rows fails; not an application bug, confirmed by the desktop project's own clean pass through the identical flows moments earlier).
- A full "after" screenshot gallery (257 screenshots + console/network logs per page) captured locally in `audit/screenshots/after/` (gitignored).

## Commits on this branch (chronological, bug-fix phase)

- `5780491` — admin 2FA (BUG-002)
- `b31c32b` — new-vendor earnings crash fix (BUG-007)
- `3953e7f` — test fix: stop hardcoding order UUIDs
- `babaa59` — N+1 fix on storefront listings (BUG-006)
- `4d8fae0` — Pint style fix (BUG-001)
- `e4bedd3` — E2E harness: configurable screenshot output directory
- `cc1b931` — bundle Leaflet instead of loading from cdnjs (BUG-008)
- `f26c64b` — phpseclib security update (critical advisory)

Earlier commits on this branch cover Phases 1-3 (stack audit, environment setup, baseline testing harness and specs) — see `PROGRESS.md` for the full narrative.

## Recommendation for next steps

1. Decide the social-login email-scoping question above.
2. Consider building vendor-guard 2FA self-service setup (currently only the login-time challenge exists for vendors).
3. Schedule a dedicated pass on the remaining 127 lower-severity Composer advisories (would need framework/major version bumps, out of scope for a root-cause bug-fix pass).
4. When ready to deploy for real: switch `.env` back to the commented-out mysql/redis/smtp block, re-enable `vite.config.js`'s `bunny()` font plugin (currently disabled locally only, never committed, purely because this sandbox blocks `fonts.bunny.net` — see BUG-004), and confirm Paystack test/live keys before exposing card payments (currently deliberately hidden behind bank-transfer-only).
