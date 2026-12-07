# Marketplace Header Polish

## Intent
Make the shop header easier to scan and its account actions easier to understand while retaining the familiar two-row marketplace layout.

## Goals and constraints
Keep the navy and gold palette, wide search bar, and second-row shop navigation. Improve control spacing, focus/hover feedback, and account-menu clarity at desktop and mobile sizes. Remove the unlabeled sign-out arrow and provide a labeled Sign out action inside the account menu.

## Approaches
- Polish the existing two-row marketplace header (selected): keeps the familiar layout and preserves space for search.
- Compress the header into one row: rejected because it reduces room for search and navigation at smaller widths.

## Implementation calls
Update the authenticated marketplace header markup and its CSS in `assets/js/app.js` and `assets/css/style.css`. Add a Sign out menu item wired to the existing logout action. Refresh asset cache versions in `index.php` and `index.html`.

## Verification
Run the Vite production build, JavaScript syntax check, and PHP syntax check.
