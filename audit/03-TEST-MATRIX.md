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

## Still to do
- Authenticated customer account pages (addresses, orders, wishlist, compare, conversations, notifications, security, 2FA setup).
- Flow-level testing (not just page-reachability): registration, login edge cases, vendor onboarding wizard, cart/checkout (Paystack BLOCKED — no test keys), after-order (cancel/return/refund), cross-role journey, admin settings actually changing behavior, N+1/perf pass.
- Security (category J) beyond the admin permission boundary: ID-swapping between customers/vendors, request tampering, rate limits, CSRF, upload validation.
