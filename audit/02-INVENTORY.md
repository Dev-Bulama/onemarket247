# 02 — Inventory (Pages, Endpoints, Flows)

Built by reading every route file, every Filament panel/resource/page class, and the mobile app's navigators + API modules — not by clicking around. Screenshot/test status is filled in during Phase 3 (see `03-TEST-MATRIX.md`); this file is the checklist that drives it.

## Pages

### Public storefront (guest, `routes/storefront.php` + `routes/web.php`)
`/`, `/shop`, `/categories`, `/categories/{cat}`, `/categories/{cat}/{sub}`, `/brands`, `/brands/{slug}`, `/collections/{slug}`, `/search`, `/products/{slug}`, `/stores`, `/stores/{slug}`, `/cart`, `/checkout`, `/checkout/confirmation/{order}`, `/contact`, `/faq`, `/terms`, `/privacy-policy`, `/about-us`, `/partnership`, `/blog`, `/blog/{slug}`, `/track-order`.

### Customer account (`web` guard, `routes/auth.php`)
`/register`, `/login`, `/two-factor-challenge`, `/forgot-password`, `/reset-password/{token}`, `/auth/social/{provider}/redirect|callback`, `/verify-email`, `/account`, `/account/security`, `/password`, `/account/profile`, `/account/addresses` (+create/edit), `/account/wishlist`, `/account/compare`, `/account/orders` (+show/track), `/account/conversations` (+show), `/account/notifications`.

**Anomaly**: no web route for self-service account deletion — only `DELETE /v1/profile` (mobile API). A logged-in web customer has no in-browser way to delete their own account. Testing note: verify in Phase 3 whether this is intended (mobile/admin-only by design) or a gap — this directly touches the TOP PRIORITY account-deletion history from earlier this engagement.

### Vendor auth (`vendor` guard, `routes/vendor.php`)
`/vendor/register`, `/vendor/register/submitted`, `/vendor/login`, `/vendor/forgot-password`, `/vendor/reset-password/{token}`.

### Agent (public only, `routes/agent.php`)
`/agent/apply`, `/agent/apply/submitted`. **No agent login/dashboard exists at all** — post-approval, an agent has no self-service portal; everything is admin-managed (`AgentResource`, `AgentSettlementResource`). Likely `NOT BUILT` rather than a bug — confirm with user.

### Admin panel (Filament, `admin` guard, `/admin/*`)
46 resources (List + Create/Edit or List/View depending on the resource — several are deliberately view-only since they're system-generated, e.g. Orders, Payments, VendorApplications, AuditLogs, ProductReviews, ProductQuestions, StockTransfers, Withdrawals):
Administrators, AgentApplications, AgentSettlements, Agents, Attributes, AuditLogs, BlogPosts, Brands, Categories, Cities, Collections, CommissionRules, Conversations, Countries, Currencies, Customers, DeliveryPartners, Disclaimers, EmailTemplates, ExchangeRates, HeroSlides, Languages, LegalPages, Orders, PaymentGateways, Payments, PickupStations, ProductQuestions, ProductReviews, ProductSpotlights, Products, Roles, Settings, ShippingCarriers, ShippingClasses, ShippingZones, States, StockTransfers, Stores, TaxClasses, TaxRates, VendorApplications, VendorOrders, VendorSubscriptionPlans, Vendors, Warehouses, Withdrawals.
Standalone pages: Analytics, AppSettings, LiveLocationTracking, MailSettings, PushSettings, SendAdminMessage, SmsSettings, TranslationManagerPage.

### Vendor panel (Filament, `vendor` guard, `/vendor/*`)
Resources: Conversations (list/view), Coupons (full CRUD), Products (full CRUD), StoreStaff (full CRUD), VendorDocuments (list/create), VendorOrders (list/view).
Pages: Analytics, Earnings, Inventory, Shipments, StoreSettings, Subscription, Withdrawals.

### Mobile app (React Native, 51 screens)
- **Auth stack**: Splash, Login, Register, ForgotPassword.
- **Customer main tabs**: Home / Categories / Search (each → ProductList, ProductDetail, Store, ChatList, ChatThread, WriteReview, Notifications), Cart (→ Checkout, AddAddress, OrderSuccess, OrderDetail), Profile (→ Addresses, AddAddress, Orders, OrderDetail, Wishlist, Compare, ProductDetail, Store, ChatList, ChatThread, WriteReview, Blog, BlogPost, Faq, Contact, Page, Preferences, LocationSharing, DeleteAccount, EditProfile, ChangePassword, VendorOnboarding, AgentOnboarding).
- **Vendor stack** (`VendorNavigator.tsx`): Dashboard, Products (→ VendorProductForm, VendorProductVariations, VendorInventory), Orders (→ VendorOrderDetail), More (→ VendorEarnings, VendorWithdrawals, VendorStaff, VendorSubscription, VendorDocuments, VendorStoreSettings, ChatList, ChatThread).
- **`ForceUpdateScreen`** — confirmed wired (not dead code): `AppNavigator.tsx` renders it conditionally via `if (updateRequired) return <ForceUpdateScreen />`, driven by `bootstrapStore`'s min-version check against the `/bootstrap` API response, before the normal stack mounts. Resolved — no action needed.

## Endpoints (API v1, `routes/api.php`, consumed only by mobile)

| Area | Routes | Auth |
|---|---|---|
| Auth | `POST auth/register`, `login` (10/min), `forgot-password`/`reset-password` (5/min), `logout`, `GET sessions`, `DELETE sessions/{id}` | last 3 sanctum |
| Webhooks | `POST webhooks/payments/{gateway}` | none (signature-verified in-controller) |
| Public onboarding | `POST vendor/apply`, `agent/apply` (5/min) | guest |
| Disclaimers | `GET disclaimers/general\|active`, `POST disclaimers/{id}/accept` (120/min) | guest |
| Public catalog | `bootstrap`, `config`, `languages`, `currencies`, `countries(+/{id}/states)`, `states/{id}/cities`, `agents`, `home`, `categories(+{slug})`, `brands(+{slug})`, `products`, `products/filters`, `products/{slug}`, `stores`, `stores/{slug}(+/products)`, `search`, `products/{slug}/reviews\|questions`, `blog(+{slug})`, `pages/*` (120/min) | guest |
| Contact | `POST contact` (5/min) | guest |
| Cart | `GET cart`, `POST cart/merge`, `POST/PATCH/DELETE cart/items(/{id})`, `POST/DELETE cart/coupons` (120/min) | guest+auth |
| Checkout | `POST checkout/init\|complete`, `GET checkout/{key}/status` (60/min) | guest+auth |
| Orders | `GET orders` (sanctum only), `GET orders/{order}(+/track)`, `POST orders/{order}/cancel` — `{order}` binds by UUID `public_id` (60/min) | mixed, see note below |
| Payments | `POST payments/{order}/initialize\|verify` (30/min) | mixed |
| Account | wishlist, compare, addresses, profile (`GET/PATCH/POST password/DELETE`), notifications, reviews, questions, conversations(+unread-count), device-tokens, location consent/ping (60/min) | sanctum |
| Vendor API | store, products(+variations+submit), attributes, inventory, orders(+status+cancel), earnings(+transactions), withdrawals(+methods+cancel), staff, subscription(+switch), documents (60/min) | sanctum + `vendor.access` |

No admin API namespace exists — admin is Filament-only, by design.

### Endpoint anomalies
1. No web route for customer self-service account deletion (see Pages note above).
2. No agent login/dashboard anywhere (web or mobile) — admin-managed only.
3. Cross-checked every `mobile/src/api/*.ts` call against `routes/api.php`: **zero mismatches found**.
4. No stubbed/placeholder route handlers found anywhere.

## Flows (per role — this is the checklist Phase 3 executes against)

### A. Customer account
Registration (valid/duplicate/weak password/missing fields/double-submit), email verification, login/logout (wrong password/unverified/suspended/session expiry/remember-me/social), forgot/reset password (incl. used/expired link), profile/photo/password change, address book, account deletion (**web: NOT BUILT, see anomaly above — mobile/API only**).

### B. Vendor onboarding
Full registration wizard (back/refresh/existing-customer-becomes-vendor), document/logo upload (valid/wrong-type/too-large), bank/payout details, store profile/URL, subscription plan, pending→approved/rejected→resubmission→suspension and what's visible in each state.

### C. Vendor operations
Dashboard figures vs DB, product CRUD (+duplicate/publish/images/variants/stock/price/discount/bulk import), order list/detail/status changes/cancellation/invoice, earnings/commission/withdrawal/payout history, reviews/messages/coupons/store settings/staff accounts.

### D. Shopping
Home/categories/search/filters/sort/pagination, product page, vendor store page, wishlist/compare/recently-viewed, reviews, cart (add/change/remove/exceed-stock/guest-cart-survives-login/price-changed/multi-vendor).

### E. Checkout and payment
Address/shipping/tax/coupon (valid/expired/used/min-spend)/totals-recalculated-server-side, Paystack success/failure/cancel/abandoned/browser-closed-before-redirect (**BLOCKED without test keys — will mock and say so**), server-side verification/webhook signature/duplicate webhook/amount mismatch, no double-order on double-submit, stock reduced once/restored on cancel, multi-vendor split + commission.

### F. After the order
Confirmation page+email, order history, tracking, invoice, cancellation/return/refund/dispute, post-delivery review.

### G. Admin
Login+dashboard figures vs DB, manage users/vendors/approvals/products/categories/orders/payments/refunds/commissions/payouts/coupons/banners/content/reports/staff-roles/settings, confirm each setting actually changes behavior.

### H. Cross-role journey (the big one)
Vendor registers → admin approves → vendor adds product → customer registers → finds it → buys with test payment → vendor processes order → customer receives+reviews → vendor earnings update → vendor requests withdrawal → admin handles payout. Screenshot every step, check every number against the DB.

### I. General pages
Header/footer/menu/links, about/contact/FAQ/terms/privacy, newsletter/contact forms, notifications, chat, language/currency switching, error pages (403/404), loading states, back/refresh on multi-step flows.

### J. Security and access
Every protected page/endpoint while logged out and as the wrong role (direct URL + direct API call), ID-swapping to reach another customer's order / another vendor's product-orders-payouts, tampering price/qty/discount/role/status in the request body, SQLi/XSS/CSRF/unsafe-uploads/rate-limits/secrets-in-bundle/sensitive-fields-in-responses. **Priority sub-items from Phase 1**: the ~27 admin Filament resources without a confirmed permission check (test each Staff role preset against each); the social-login email-lookup not scoped to `user_type=customer`.

### K. Performance and quality
N+1 queries, missing indexes, unpaginated lists, oversized images, slow pages, basic accessibility, page titles/meta.

## Reconciliation (filled in at end of Phase 3)
Pages in inventory vs. pages captured, with a reason for each gap — not yet applicable, Phase 1 only.
