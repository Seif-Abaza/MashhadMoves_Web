# ADR-003: Match the live admin sidebar by extracting the rendered DOM

## Status
Accepted

## Date
2026-11-22

## Context
The local sidebar used a different grouping and order from the live platform (9 flat partitions vs. 6 grouped sections with nested dropdowns). Manual translation from screenshots would be ambiguous about nesting and active states.

## Decision
Use real-browser extraction as the source of truth:

1. Log into both dashboards with Playwright (Node + system Chromium at `/snap/bin/chromium` — the Playwright MCP server had a broken storage-state path, so the Node API was used).
2. Recursively walk `.sidebar ul.side-menu` and serialize partitions, menu labels, hrefs and nested children.
3. Rewrite `resources/views/admin/layout/sidebar.blade.php` to reproduce the live tree exactly, keeping local route names and translation keys.
4. Added 22 new `label.*` keys and corrected `settings` → `Settings`.

Live structure now mirrored: Dashboard → Content Management (Types, Content Setup, Content Display, Content Library) → Users & Profiles → Engagement → Monetization & Finance → Settings (Settings, Advertising, Access Control) → Logout.

## Alternatives Considered

### Copy live Blade source
- Pros: exact.
- Cons: not accessible; only rendered HTML is available. Rejected.

### Screenshot-driven manual rewrite
- Cons: hidden submenus, active-state rules and exact labels would be guesswork. Rejected.

## Consequences
- Verified programmatically: 60 entries in each tree, **exact match** on text, href, order and nesting.
- All 43 unique links returned HTTP 200; active state on `/admin/category` highlights both the parent `Content Setup` and child `Categories`.
- The comparison scripts live in `/tmp/opencode/` (ephemeral; re-create if needed).
