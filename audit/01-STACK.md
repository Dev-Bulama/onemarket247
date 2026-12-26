# 01 — Stack Audit

Verified by reading actual manifests, config, routes, models, and migrations — not the docs/README. Where the existing `docs/architecture/*.md` turned out to be aspirational rather than real, that's called out explicitly below.

## Stack

- **Backend**: Laravel **13.40.0** (framework constraint `^13.8`), PHP **^8.3** (running 8.3.6). One monolith, not split services.
- **Admin/Vendor UI**: Filament **5.6**, two panels (`AdminPanelProvider`, `VendorPanelProvider` — registered in `bootstrap/providers.php`). No separate admin login controller (plain Filament Livewire form on the `admin` guard); vendor panel's login is a custom controller (`App\Http\Controllers\Vendor\AuthenticatedSessionController`) that adds a TOTP 2FA challenge step the admin panel does not appear to have.
- **Storefront**: Blade + Alpine.js, server-rendered, Vite **8.0** + Tailwind **4.0** for assets (`package.json` at repo root — only `build`/`dev` scripts, no test/lint scripts defined there).
- **Mobile**: React Native **0.76.5** (bare workflow, not Expo — native `android/`/`ios/` dirs committed), React 18.3.1, TypeScript 5.0.4, Zustand for state, React Navigation 6. 51 screens across customer and vendor stacks (see `02-INVENTORY.md`).
- **API**: `routes/api.php`, versioned under `/api/v1/*`, Sanctum bearer tokens, consumed only by the mobile app (the storefront's own AJAX-ish bits, e.g. cart, go through session-authenticated web routes, not this API).
- **Package managers**: Composer 2.8.12, npm 10.9.9 (root npm for web assets, separate `mobile/` npm project). Node v22.23.5 installed (mobile's `package.json` only requires `>=18`).
- **Test runner**: Pest 4.7 (`pestphp/pest-plugin-laravel`), PHPUnit 12.5.12 underneath.

## Structure

```
app/
  Actions/        business logic units (checkout, payment, onboarding, etc.)
  Auth/           custom auth guard/provider glue
  Console/        5 artisan commands (see Background work)
  Enums/          backed enums (UserType, OrderStatus, VendorStatus, ...)
  Exceptions/
  Filament/       Admin/ (47 resources + 8 pages) and Vendor/ (6 resources + 7 pages)
  Http/           Controllers (Storefront/, Api/V1/, Vendor/, Auth/, Delivery/), Middleware, Requests, Resources
  Listeners/
  Models/         107 Eloquent models, all default table naming
  Notifications/  ~16 classes — mail/push/SMS/DB all fan out from here, no app/Mail/ directory at all
  Policies/       16 policy classes
  Providers/      AppServiceProvider, MailConfigServiceProvider, Filament/{Admin,Vendor}PanelProvider
  Services/       PaystackGateway, TwoFactorAuthenticationService, etc.
  Support/        helpers (Money formatting, analytics, mail template keys, ...)
mobile/src/
  api/            thin axios wrappers, one per domain, matched 1:1 against routes/api.php (verified, zero mismatches found)
  components/, screens/, navigation/, store/ (Zustand), config/, types/
```

**Important correction vs. `docs/architecture/01-system-architecture.md`**: that doc describes business logic living under `app/Domain/{Module}/` — **this directory does not exist anywhere in the repo**. Real code is flat under `app/Actions/`, `app/Services/`, `app/Http/Controllers/`. The docs/architecture folder is a **pre-build planning doc**, not as-built documentation — treat everything in it as a hypothesis to verify, not a source of truth (confirmed stale in at least two more places below).

**Request lifecycle** (`bootstrap/app.php`, Laravel 13's new single-file bootstrap, no `Kernel.php`):
- `routes/web.php` (storefront + customer account + vendor/agent public forms, further split into `routes/{storefront,auth,vendor,agent}.php` includes) and `routes/api.php` (mobile) are the two entry points, plus `routes/console.php` for artisan/scheduled commands.
- Web middleware stack appends: visitor-id cookie, locale, display-currency, delivery-location, storefront nav sharing, active-disclaimer sharing.
- API middleware stack appends: API locale + API display-currency resolution.
- All API exceptions render through a single `ApiResponse::exception()` renderer (not per-controller try/catch) — confirms the "one envelope" claim in `docs/architecture/01-system-architecture.md` §6 **is accurate** (spot-checked, this part of the docs matches reality).
- Browser → route → Form Request (validation + `authorize()`) → Controller (thin) → Action/Service (business logic, wrapped in `DB::transaction()` for financial/multi-table writes, per code read during this engagement's own order/shipment work) → Eloquent → MySQL (prod) / SQLite (local, see Health) → API Resource or Blade view back out.

## Database

- **Engine**: `.env.example` targets MySQL 8+ for staging/production; SQLite is explicitly sanctioned in-repo for local smoke-testing. `config/database.php` default fallback is `sqlite` if `DB_CONNECTION` is unset.
- **Migrations**: 142 files, ~121 tables. Rough domain breakdown: Auth/user (16), Vendor/agent (17), Catalog (24), Orders/payments (19), Shipping/logistics (14), Chat/comms (7), Reviews/engagement (8), Admin/platform/misc (18).
- **Models**: 107 in `app/Models/`. SoftDeletes used on exactly 12: `Address, BlogPost, Brand, Category, ChatMessage, Collection, Product, ProductQuestion, ProductReview, Store, Vendor, Warehouse`. Everything else — including `Order`, `VendorOrder`, `Payment`, `Shipment`, `User` — is **hard-delete only**. This is directly relevant to this engagement's earlier bug history: a raw/bypassed delete of a hard-deleted-by-default row (or a soft-deleted `Vendor`/`Store` deleted outside Eloquent) is exactly what produced the ghost-account and orphaned-store bugs fixed earlier this session.
- **Global scopes**: `BelongsToVendorScope` applied to `Conversation, Product, Store, VendorDocument, VendorOrder, Warehouse` — no-op unless the acting guard is `vendor`, then auto-filters to `vendor_id = actingVendorId()`. Defense-in-depth, not the only isolation layer (see Auth section).
- **Seeders**: `DatabaseSeeder` (the real entry point) chains 12 required seeders (roles/permissions, geography, currency, language, settings, subscription plans, payment gateway row, commission rules, shipping, attributes, email templates, legal pages) then creates `admin@onemarket247.test` / `password`. `DemoCatalogSeeder` (25 demo products/vendors/stores, opt-in, skips once seeded) and `HeroImageSeeder` (deliberately excluded from `DatabaseSeeder` — pulls random stock photos from a public API keyed by text; its own docblock documents a past incident where it returned an unrelated photo for the homepage hero) are both demo-only/opt-in.
- **Spot-check** (8 models across domains: User, Vendor, Store, Product, Order, VendorOrder, Shipment, ProductReview): no model/migration mismatches found.

## Auth

| Surface | Guard | Mechanism | 2FA |
|---|---|---|---|
| Storefront/customer | `web` | session, scoped provider (`allowed_user_types: ['customer']`) | — |
| Vendor panel | `vendor` | session, scoped provider (`['vendor_owner','vendor_staff']`); custom login controller | **Yes** — TOTP challenge via `pragmarx/google2fa` when enabled |
| Admin panel | `admin` | session, scoped provider (`['super_admin','admin','staff']`); plain Filament native login | **Not found wired** — no 2FA challenge step located in the admin login path (only the vendor path stashes pending auth for a challenge). **Flag for Phase 3**: confirm whether an admin with 2FA enabled is actually challenged, or whether this is a real gap. |
| Mobile API | `sanctum` | bearer token, actor separation via **token abilities** (`customer:*`/`vendor:*`), not provider scoping | Supported in `AuthController::login()` (checks `hasTwoFactorEnabled()`, requires `two_factor_code`) |

- **Roles**: Spatie permission guards `admin` and `vendor`. Admin presets: `Super Admin` (`*`), `Admin` (all ~50 permissions), `Catalog Staff`, `Support Staff`, `Finance Staff` (each a real subset). Vendor presets: `Vendor Owner` (`*`), `Vendor Staff - Products`, `Vendor Staff - Orders`.
- **UserType enum** (`SuperAdmin, Admin, Staff, VendorOwner, VendorStaff, Customer, Delivery, Affiliate`) is the coarse "which guard can this login even reach" gate; Spatie roles are the fine-grained "what can they do inside that guard" layer. They don't overlap.
- **Server-side enforcement spot-check** (8 endpoints: order view, address update/delete, vendor-order cross-vendor access, product cross-vendor access, 3 admin Filament resources): all had real server-side checks (Policy or `canViewAny()`/`canEdit()` using `auth()->user()->can(...)`), not UI-only gating.
- **Open gap, needs a Phase 3 pass**: only 20 of 47 admin Filament resources reference any permission check at all in a quick grep; the other ~27 were not individually verified. **Recommend testing each Staff role preset (Catalog/Support/Finance) against every admin resource directly by URL in Phase 3**, since an unchecked resource would default to "any authenticated admin-guard user can open it."
- **No Policy class** exists for `Category`, `Brand`, `User`/`Administrator`, `Settings` (and others) — these rely entirely on the Filament resource's own override, which is the same gap as above.
- **Social login quirk**: `RegisterOrLoginSocialUserAction` looks up an existing user by email **without restricting to `user_type = customer`**. If a vendor-owner or admin completes Google OAuth with their own account's email, they get logged into the `web` (customer) guard on that same account — including a newly-created `CustomerProfile` for an admin/vendor who never had one. Not a cross-account leak (still their own email), but likely an unintended side effect worth a product decision, not a code bug to silently "fix" — **flagged for the user, not fixed**, per the ground rule on business-rule ambiguity.
- **Email verification**: enforced server-side only on product reviews/Q&A/helpful-votes (`verified` middleware) — **deliberately not required for cart or checkout** (explicit code comment confirms this is intentional). Phase 3 should test *for* this behavior, not assume it's a bug.
- Apple social login is genuinely "architecture only" (package not installed, clean "not configured" redirect) — matches `.env.example`'s own comment, confirmed accurate.

## Integrations

| Integration | Where | Config source | Status |
|---|---|---|---|
| Payments (Paystack) | `app/Services/Payment/PaystackGateway.php`, `app/Actions/Payment/*`, `Api/V1/{PaymentController,PaymentWebhookController}` | `payment_gateways` DB table, env-seeded once | **Fully wired** — webhook HMAC-SHA512 signature verification implemented, idempotent via unique `(gateway, event_id)`, always re-verifies server-side rather than trusting webhook payload. **BLOCKED for live/sandbox testing**: `PAYSTACK_*` keys all blank in this sandbox. |
| Email | Laravel Notifications only, no `app/Mail/` | `config/mail.php` + DB-driven `MailSetting`/`EmailTemplate`, applied at runtime by `MailConfigServiceProvider` | Wired; `.env.example`'s `127.0.0.1:2525` is a local catcher address, safe as-is for Phase 2/3. |
| SMS/OTP | `app/Notifications/Channels/AfricasTalkingChannel.php` | **DB-only** (`SmsSetting` — username/api_key/sender_id/sandbox flag), **no env var at all** | Built, has its own sandbox toggle, currently inactive (`is_active=false`, nothing seeded) in this sandbox. 2FA itself is TOTP (Google Authenticator), not SMS. |
| Push | `app/Notifications/Channels/OneSignalChannel.php` | **DB-only** (`PushSetting`) | Wired to `AdminBroadcastNotification` and `NewChatMessageNotification`; order-status notifications appear mail-only, not push — confirm in Phase 3 if that's intended. |
| Storage | `config/filesystems.php` | `FILESYSTEM_DISK` (local in sandbox), `AWS_*` for prod S3 | `local` disk active; S3 fully configured but unused here, by design. |
| Maps | — | — | **Not built** — no Google Maps/Mapbox anywhere. "Geolocation" in this app means (a) live lat/lng sharing (no map rendering) and (b) IP→country resolution for analytics via `ip-api.com`, out-of-band, rate-limited. |
| Shipping/logistics | `ShippingCarrier/Class/Zone/Rate`, `Shipment`, `DeliveryPartner/Request/Assignment` models + Filament resources | — | Rich pre-built domain; vendor assigns a carrier, admin can override (added this engagement). |
| Social login | `SocialAuthController`, Google/Facebook via Socialite | `GOOGLE_CLIENT_ID/SECRET`, `FACEBOOK_CLIENT_ID/SECRET` | **BLOCKED for live testing** — both blank in sandbox. Code path reviewable, not click-testable without real OAuth app credentials. |
| Analytics | `SiteVisit`, `VisitorAnalytics`, `IpGeolocationResolver` | — | First-party, self-hosted page-view + country tracking. No third-party analytics (GA/Mixpanel/Segment) anywhere. |

## Background work

- **Queue**: `QUEUE_CONNECTION=sync` everywhere (sandbox and `.env.example`) — **no `app/Jobs/` directory exists at all**; everything runs inline, by design, per an explicit code comment.
- **Scheduled tasks** (`routes/console.php`, Laravel 13 convention — no `Kernel.php`): `queue:prune-failed --hours=48` (daily), `analytics:resolve-site-visit-countries` (hourly), `location:prune-history` (daily).
- **Artisan commands** (`app/Console/Commands/`, 5 total): `BackfillVendorWarehouses`, `PruneLocationHistory`, `RepairOrphanedVendorAccounts` (added this engagement), `ResetDemoCatalog` (added this engagement), `ResolveSiteVisitCountries`.
- **Webhooks**: exactly one — `POST /api/webhooks/payments/{gateway}`, intentionally unauthenticated (signature-verified in-controller instead).
- **Broadcasting/websockets**: **not configured** — `config/broadcasting.php` isn't even published, `BROADCAST_CONNECTION=log` is vestigial. No Pusher/Reverb/Echo client anywhere in `mobile/src`. Chat is delivered via push/mail/DB notification and almost certainly polled by the mobile app, not pushed over a live socket.

## Environment variables

- `env()` is called **only inside `config/*.php`** (zero direct calls in `app/`/`bootstrap/`/`routes/`) — correct Laravel convention, no gap between code and `.env.example` found. Every business-relevant variable in `.env.example` (103 lines) is accounted for.
- **Not env-driven at all** (DB-backed instead, configured live via admin panel): OneSignal (push) and Africa's Talking (SMS) credentials. Don't look for these in `.env` — they live in `push_settings`/`sms_settings` tables.
- **Blocked integrations in this sandbox for lack of credentials** (ground-rule item — collecting as a question for the user, not fixing myself):
  1. Paystack test/sandbox keys (`PAYSTACK_PUBLIC_KEY`/`SECRET_KEY`/`WEBHOOK_SECRET`) — needed for any real payment-flow testing (mocked testing can still happen, see Phase 3 plan).
  2. Google/Facebook OAuth app credentials — needed for a real social-login click-test.
  3. OneSignal App ID + REST key, and Africa's Talking credentials (ideally sandbox mode) — needed to verify push/SMS actually deliver, vs. just reading the code.
- **Mobile config is not env-driven** (RN has no runtime `.env` by default): `mobile/src/config/api.ts` hardcodes `LOCAL_API_URL` (Android emulator loopback `10.0.2.2:8000`) and `PRODUCTION_API_URL` constants. **Important for Phase 2/3**: the app's bootstrap call (`BOOTSTRAP_URL`) **always hits `PRODUCTION_API_URL` regardless of dev mode** — a locally-run mobile build will still try to talk to the real production API first unless this is patched for a test build. This needs a decision before any mobile E2E testing happens locally (see Phase 1 summary/questions below).

## Hosting

- `docs/architecture/12-deployment-roadmap.md` describes a target of PHP-FPM + Nginx + MySQL 8 + Redis 6 + Supervisor + cron, GitHub Actions CI running lint/static-analysis/tests, zero-downtime symlink-swap deploys. **This is aspirational, not fully real** — see Health below for what the actual CI does.
- Real CI (`.github/workflows/tests.yml`): triggers on push to `master`/`*.x` and on PRs (note: this sandbox's git remote only exposes the working branch, so I could not independently confirm the repo's actual default branch name matches `master`). Steps: checkout → setup PHP (matrix 8.3/8.4/8.5) → `composer install` → copy `.env.example` → `key:generate` → `php artisan test`. **That's it** — no Pint, no static analysis (phpstan isn't even a dependency, despite the deployment doc claiming a `phpstan analyse` CI stage), no mobile lint/typecheck/test step, no frontend asset build verification. This is a real gap between documented and actual CI rigor.
- No live/staging URL was provided for this engagement — nothing external was touched.

## Health

- **Composer**: `vendor/` in sync, nothing to install.
- **Pint** (`--test`, dry run): **1 file fails** — `tests/Feature/Api/V1/CheckoutOrdersPaymentsTest.php` (import ordering/unused imports). Test code only, not application code. Trivial Phase 4 fix.
- **Full Pest suite**: **1140 passed / 1140 total, 0 failed**, 3435 assertions, ~320s. Clean.
- **`composer audit`**: 145 advisories across 30 packages (1 critical — `phpseclib/phpseclib` AES-GCM DoS, transitive; 28 high, mostly `laravel/framework`/`filament`/`symfony`/`guzzle` sub-dependencies; 74 medium; 21 low). Likely resolvable via `composer update` within existing constraints, **not verified** (would touch the lockfile, out of scope for a read-only Phase 1 check) — recommend doing this early in Phase 4.
- **Mobile `tsc --noEmit`**: 0 errors.
- **Mobile `eslint`**: 0 errors, 253 warnings (all stylistic — missing braces, inline styles; 143 auto-fixable).
- **`npm audit` (mobile)**: 36 vulnerabilities (2 critical — `cross-spawn`, `shell-quote`, both React Native CLI build-tooling dev-dependencies, not shipped in the app bundle; 19 high mostly `ws` DoS, also dev-tooling; 10 moderate; 5 low).
- **No MySQL server installed in this sandbox** (`php8.3-mysql` driver extension present, but no `mysqld`/`mysql` binary) and **no Redis server running** (binary present, not started). This matters for Phase 2 — see below.
- **Missing PHP extensions vs. the deployment doc's stated requirements**: `bcmath` and `imagick` are not loaded (only `gd` is, as a fallback for image processing). `brick/money` (the money value-object library) falls back to native-PHP arithmetic without `bcmath`/`gmp` — tests still pass, but this is a precision-robustness gap from the documented target, worth fixing in Phase 2 by installing the extension rather than leaving it silently degraded.

## Code red flags

- No TODO/FIXME/dd()/dump()/var_dump() left in `app/` or `resources/views/` (grep hits were all false positives — `Money::add()`, `classList.add()`).
- No stubbed/not-implemented handlers found anywhere in routes, controllers, or Filament resources.
- No dead `href="#"` links in Blade views; one intentional empty `onPress={() => {}}` in mobile (a modal backdrop no-op, not a dead button).
- No hardcoded secrets or unexpected production URLs in mobile source beyond the documented `LOCAL_API_URL`/`PRODUCTION_API_URL` constants.
- `DemoCatalogSeeder`'s placeholder-image step calls the external `picsum.photos` — proxy-blocked in this sandbox (403), degrades gracefully (suite still passes), but **flag for Phase 2/3**: confirm demo seeding doesn't silently leave broken image placeholders when run fully offline.
- `routes/api.php`'s order endpoints bind `{order}` by its public UUID (`public_id`), not the numeric PK — unguessable-key-based access control rather than an explicit ownership check at the route layer; the ownership check still exists at the Policy layer for authenticated access. Worth exercising directly in Phase 3's security pass (J).

## Open questions for the user (collecting, not blocking other work)

1. **Payment/OAuth test credentials**: do you have Paystack test-mode keys, and/or a Google/Facebook OAuth app, you can provide so Phase 3 can exercise real (sandboxed) payment and social-login flows instead of only reading the code? If not, I'll mark those `BLOCKED` with that reason and test everything else around them.
2. **Mobile local testing**: the mobile app's bootstrap call always targets the real production API (`PRODUCTION_API_URL`), even in a local dev build. To test the mobile app against our local/test backend instead of production, I need to temporarily point it at a local URL for testing purposes only (never committed, never pointed at production from here). Confirm you're OK with that local-only change, or tell me if there's an existing override mechanism I'm missing.
3. **Admin 2FA**: I could not find a 2FA challenge step wired into the admin panel's login path (only the vendor panel has one). Is this intentional (2FA is vendor-only by design) or a gap I should treat as a bug?
