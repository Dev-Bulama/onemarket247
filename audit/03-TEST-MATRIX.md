# 03 — Test Matrix

`ID | Role | Flow | Steps | Expected | Actual | Status | Evidence | Bug ID`

## I/D — General + guest shopping pages
All 29 guest-accessible page types (home, shop, categories, brands, collection, search, product ×3 variants, stores, cart, contact/faq/terms/privacy/about/partnership, blog ×2, track-order, login/register/forgot-password, vendor register/login, agent apply, admin login) — both 1440×900 and 390×844. **PASS** — all 58 checks returned <400, screenshots + console/network logs in `audit/screenshots/before/` (prefix `D-`). Evidence: `audit/e2e/A-guest-pages.spec.js`.

## G — Admin (Super Admin)
All 55 admin pages (46 resources + hero-slides/analytics/app-settings/mail-settings/push-settings/sms-settings/send-admin-message/translation-manager-page) — both viewports. **PASS** — all 110 checks returned <400. Spot-checked Vendors and Orders list pages visually: correct data, correct status-badge coloring, correct contextual actions per state (Approve/Reject for pending vendor, Suspend/Reactivate for approved/suspended, etc.), all 16 `OrderStatus` values rendering with distinct badges. Evidence: `audit/e2e/G-admin-pages.spec.js`.

## G/J — Admin Staff role permission boundaries
Phase 1 flagged only ~20/47 admin resources with a *visible* permission check; investigated further and found the other ~27 are gated via a shared `GatedByPermission` trait (invisible to a per-file grep) — so all 47 are gated one way or another. Verified the boundary for real, two ways:
- Real browser session (Playwright, logged in through the actual Filament login form) as Finance Staff → `/admin/payments` → 200 (in their permission set). As Catalog Staff → `/admin/products` → 200 (in their permission set).
- HTTP feature test (Pest) for the restrictive direction: Catalog Staff, Support Staff, and Finance Staff all correctly **403** on `/admin/payments`, `/admin/withdrawals`, `/admin/administrators`, `/admin/roles` (resources outside their permission set).

**PASS.** (One false alarm caught and corrected along the way: an early version of the Pest test omitted seeding `RolePermissionSeeder`, so the test staff users had zero roles — made every resource look 403, including ones that should be allowed. Fixed by seeding roles in `beforeEach`, matching the project's own existing test convention; re-verified against a real browser session before trusting the corrected result.) Evidence: `tests/Feature/Filament/AdminStaffPermissionBoundaryTest.php`, commit `76815ec`.

## C — Vendor operations (approved vendor)
All 14 vendor panel pages (dashboard, analytics, conversations, coupons, earnings, inventory, products, shipments, store-settings, store-staff, subscription, vendor-documents, vendor-orders, withdrawals) — both viewports. **PASS** — all 28 checks returned <400. Evidence: `audit/e2e/C-vendor-pages.spec.js`.

## Mobile app
No Android/iOS emulator or SDK exists in this sandbox (confirmed in Phase 1). All 51 mobile screens: **BLOCKED** — "no device/emulator available in this environment." Mobile's actual behavior is covered indirectly through the existing Pest API test suite (extensive coverage of `routes/api.php` already existed before this engagement) plus direct HTTP checks against the local server where needed.

## A — Authenticated customer account pages
All 11 `/account/*` + `/two-factor-authentication` pages, both viewports, with real seeded data (an address, a conversation with a chat message, 16 orders across every status). **PASS** — all reachable, all correctly rendering real data (spot-checked orders list, addresses, conversations screenshots). Evidence: `audit/e2e/B-customer-account.spec.js`.

## E — Cart + checkout (full flow)
Add to cart → view cart → checkout with a saved address → place order → confirmation page. **PASS**, verified end to end with a real browser session: correct cart contents/totals, correct order creation, correct bank-transfer payment instructions on the confirmation page. Resolved the Phase 1 "Paystack test keys" open question: card payment is deliberately not exposed yet ("Card payments aren't available yet — please pay by bank transfer for now"), so the live path doesn't touch Paystack at all — nothing to mock. Evidence: `audit/e2e/E-cart-checkout.spec.js`.

## B — Vendor onboarding (full loop)
Guest fills the 4-step wizard (business/store/banking/documents+terms) with real file uploads → submits → admin approves from the Filament panel → emailed password-reset link (read from the log mailer) → vendor sets a password → lands on vendor login with a success message. **PASS**, fully verified end to end including both notification emails (applicant-received, admin-notified) firing correctly and the approval correctly creating Vendor + Store + User records. Evidence: `audit/e2e/B-vendor-onboarding.spec.js`.

## J — Security / IDOR spot checks
Targeted the most money/privacy-adjacent cross-tenant surfaces: customer-to-customer address overwrite (web + mobile API), vendor-to-vendor order access via the Filament panel. **PASS** — both protected (via `AddressRequest::authorize()` and Filament's scoped query respectively). See `tests/Feature/Security/`.

## F — After-order actions
Order cancellation: a not-yet-shipped order can be cancelled by its customer (status updates, totals struck through correctly); a delivered order correctly has no cancel option. **PASS**. No return/refund/dispute self-service flow exists for customers (only cancel) — not a gap, just the current scope; noted for the final report. Evidence: `audit/e2e/F-after-order.spec.js`.

## K — Performance (N+1 query check)
Checked admin orders list, vendor orders list, and the storefront shop page for query-count scaling as record count grows (the standard N+1 signature). Admin and vendor listings: flat, no issue. Shop page: **FAIL** — confirmed N+1, logged as **BUG-006**, fix scheduled for Phase 4. Evidence: `tests/Feature/Performance/ListingPageQueryCountTest.php`.

## J — Registration edge case
Registering with an email that's already in use shows a proper validation error, no server error. **PASS**. CSRF: confirmed no routes are exempted from `VerifyCsrfToken` (framework default applies everywhere).

## Still to do (lower priority from here — core flows are now covered)
- Deeper security fuzzing (request tampering beyond IDOR, upload validation edge cases).
- Cross-role journey (H) as one continuous session — individually, every role's core actions are now verified; a single unbroken run end-to-end hasn't been done as its own pass.
- Mobile: confirmed BLOCKED for visual testing (no emulator in this sandbox); API-level coverage already exists via the pre-existing Pest suite.
