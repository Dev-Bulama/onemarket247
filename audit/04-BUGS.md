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
- **Root cause**: not yet investigated — scheduled for Phase 4 cosmetic pass
- **Fix / commit / retest**: pending

## Candidates noted in Phase 1, not yet confirmed as bugs (will become BUG-### once reproduced in Phase 3)
- Admin panel has no confirmed 2FA challenge step in its login path (vendor panel has one) — pending user clarification on whether this is intentional.
- ~27 of 47 admin Filament resources have no confirmed permission check beyond panel-guard membership — needs a per-resource, per-Staff-role-preset test pass in Phase 3 before any can be logged as a real bug.
- Social login's email lookup isn't scoped to `user_type=customer` — pending user decision on whether this is acceptable.
- `composer audit`: 145 advisories (1 critical, transitive `phpseclib`) — recommend a plain `composer update` within existing constraints early in Phase 4, to be verified it doesn't break anything, not logged as an individual bug per advisory.
- `npm audit` (mobile): 36 vulnerabilities, all in RN CLI build-tooling dev-dependencies, not shipped in the app bundle — low priority.
- Missing `bcmath`/`imagick` PHP extensions in this sandbox vs. documented requirements — `brick/money` silently falls back to native arithmetic. Will fix by installing the extension in Phase 2, not logging as an app bug (sandbox/environment issue, not a code defect).
