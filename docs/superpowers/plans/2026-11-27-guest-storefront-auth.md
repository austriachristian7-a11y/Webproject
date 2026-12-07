# Guest Storefront Login and Signup Implementation Plan

**Goal:** Show the shop to unauthenticated visitors with clear Log in and Sign up controls in the header.

**Architecture:** Reuse `storePage()` and the public products, categories, and store-banner APIs. Add a guest variant to the existing marketplace shell and send account-only actions to the current auth form; after authentication the app returns to the store.

**Tech Stack:** Vanilla JavaScript, PHP, CSS, Vite.

**Spec:** `docs/superpowers/specs/2026-11-27-guest-storefront-auth-design.md`

## Global Constraints
- Preserve existing registered customer and administrator flows.
- Guest access is read-only; checkout, orders, and appointments require sign-in.
- Use the existing login and registration form and API.

## Review Focus
- Initial session without an account: visitor should land on the shop instead of the login form.
- Guest clicks Log in or Sign up: existing auth form should appear in the requested mode.
- Guest attempts a protected route: app should show the login form and retain the store as the return destination.
- Registered customer login/signup: storefront should render after authentication.
- Mobile viewport: both auth actions remain visible and tappable.

---

### Task 1: Guest storefront entry and header

**Files:**
- Modify: `assets/js/app.js`
- Modify: `assets/css/style.css` if responsive guest controls need additional rules.

**Interfaces:**
- Use `switchAuth('login'|'register')` for the existing form.
- Use `api('session')`, `api('products')`, `api('categories')`, and `api('store-banner')` as currently defined.

- [x] Permit a guest marketplace header with Log in and Sign up buttons.
- [x] Boot a user with no session into the existing store view.
- [x] Gate checkout, order, and appointment routes behind login while preserving `state.page = 'store'` as the post-auth return destination.
- [x] Keep authenticated customer and admin header behavior intact.
- [x] Verify with `npm run build` and `C:/xampp/php/php.exe -l api.php`.
