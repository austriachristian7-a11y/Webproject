# Marketplace Header Polish Implementation Plan

**Goal:** Improve header spacing, action clarity, and account menu usability without changing the two-row store layout.

**Architecture:** Keep the existing marketplace shell and update the authenticated action markup and its responsive CSS. Route the new Sign out menu action through the existing `#logoutBtn` handler.

**Tech Stack:** Vanilla JavaScript, CSS, PHP, Vite.

**Spec:** `docs/superpowers/specs/2026-11-27-marketplace-header-polish-design.md`

## Global Constraints
- Preserve the navy and gold palette and current header navigation destinations.
- Preserve guest Log in, Sign up, and Cart actions.
- Use the current logout/session behavior.

## Review Focus
- Authenticated desktop header: account menu clearly names its actions; no unexplained logout glyph remains.
- Authenticated mobile header: buttons remain legible and account menu fits the viewport.
- Guest header: Log in, Sign up, and Cart remain unchanged.
- Keyboard usage: focus and expanded state are visible/announced.
- Header routing: Sign out invokes the existing logout behavior.

---

### Task 1: Polish marketplace header controls

**Files:**
- Modify: `assets/js/app.js`
- Modify: `assets/css/style.css`
- Modify: `index.php`
- Modify: `index.html`

**Interfaces:**
- Account menu actions use `data-market-account-route`.
- Sign out triggers the existing `#logoutBtn` click handler.

- [x] Improve authenticated account, order, and cart control hierarchy and hit areas.
- [x] Add a clear Sign out item to the account menu and remove the standalone arrow.
- [x] Keep guest header actions and destinations as they are.
- [x] Add visible keyboard focus and responsive styles.
- [x] Verify with the Vite build and syntax checks.
