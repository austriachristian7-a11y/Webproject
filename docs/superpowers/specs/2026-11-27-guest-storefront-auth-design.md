# Guest Storefront with Login and Signup

## Intent
New visitors should see the shop home page first and have clear ways to log in or create an account from its header.

## Goals and constraints
Reuse the current storefront, public catalog APIs, and existing authentication form. Guests can browse products, categories, search, and banners. Actions that need a customer account, including checkout, orders, and service appointments, route to sign-in. After login or signup, return to the store.

## Approaches
- Reuse the existing storefront and add guest header controls (selected): keeps the same shop content and avoids maintaining duplicate pages.
- Build a separate public storefront: rejected because it duplicates the current catalog and page layout.

## Implementation calls
In `assets/js/app.js`, boot unauthenticated sessions into the existing store page, reuse the marketplace header with guest-specific Log in and Sign up buttons, and gate account-only routes. Keep `index.php` and `index.html` auth markup unchanged. Add responsive header styling in `assets/css/style.css` only if needed.

## Verification
Run the Vite production build and PHP syntax check. Do not add a test framework for this small UI change.
