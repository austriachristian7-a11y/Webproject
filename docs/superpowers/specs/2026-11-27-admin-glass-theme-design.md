# Admin Glass Theme

## Intent
Bring the admin portal closer to the supplied dark seller dashboard reference, using a glassy visual treatment.

## Goals and constraints
Apply a deep navy background, translucent blurred sidebar/top bar/cards, fine cool borders, and cyan highlights across admin screens. Preserve current dashboard data, permissions, links, interactions, and responsive behavior. Keep customer pages unchanged.

## Approaches
- Add an admin-scoped glass theme to the existing portal (selected): reuses all markup and avoids changing working admin flows.
- Rebuild the admin dashboard layout and components: rejected for this request because the visual style is the requested focus and the current components already provide the needed functions.

## Implementation calls
Add scoped CSS in `assets/css/style.css` for the admin shell, cards, tables, forms, charts, menus, badges, and buttons. Refresh the stylesheet cache version in both HTML entry files. No data or backend changes.

## Verification
Run JavaScript syntax check, PHP syntax checks, and the Vite production build. Inspect admin CSS scope to ensure the customer storefront is unaffected.
