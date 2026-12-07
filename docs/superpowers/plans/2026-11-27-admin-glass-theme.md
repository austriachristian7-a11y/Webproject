# Admin Glass Theme Implementation Plan

**Goal:** Give the seller portal a responsive dark glass appearance based on the supplied reference.

**Architecture:** Keep current admin markup and behavior, adding CSS overrides scoped to `#appView.admin-portal`. Leave the customer marketplace styles alone.

**Tech Stack:** CSS, Vanilla JavaScript, PHP, Vite.

**Spec:** `docs/superpowers/specs/2026-11-27-admin-glass-theme-design.md`

## Global Constraints
- Only the admin portal receives the dark glass theme.
- Preserve existing admin navigation, permissions, data, and interactions.
- Maintain readable contrast and responsive layouts.

## Review Focus
- Customer store remains light and unchanged.
- Admin cards, tables, forms, menus, and charts remain legible over translucent surfaces.
- Sidebar collapse and mobile admin navigation still work.
- Existing status colors remain distinguishable on dark cards.
- No backend or API behavior changes.

---

### Task 1: Scope the glass theme to the admin portal

**Files:**
- Modify: `assets/css/style.css`
- Modify: `index.php`
- Modify: `index.html`

**Interfaces:**
- Scope selectors beneath `#appView.admin-portal` or `.admin-portal`.
- Preserve existing admin class names and layout breakpoints.

- [x] Add navy glass surfaces and cyan focus/highlight styling.
- [x] Restyle cards, table rows, controls, charts, and popovers for contrast.
- [x] Keep mobile and collapsed-sidebar behavior intact.
- [x] Bump the stylesheet cache key in both entry files.
- [x] Verify syntax and Vite production build.
