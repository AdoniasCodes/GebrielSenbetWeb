# GebrielSenbetWeb: project rules

- Single church (Gebriel); Mariam is a serving location only. Departments are self-running sub-orgs. Domain model memory `project_domain_model` is authoritative.
- Prod host: mekaneselamss.com (cPanel user `mekanefh`). Deploys are MANUAL: push to GitHub, then Eyoel clicks cPanel → Git Version Control → Update from Remote + Deploy HEAD Commit. Straight after a deploy with new migrations, admin > Settings > "Update database".
- Never run the admin Reset tool (`load_demo` / `wipe_clean`) against prod without explicit approval, it wipes operational data.
- Demo/test accounts: recreate with `scripts/seed_demo_users.php` (non-destructive) rather than the Reset tool when only logins need fixing.
- Bilingual EN/አማርኛ labels on all user-facing pages; design tokens per `project_design_system` (primary #16357e).
- Vanilla PHP + vanilla JS + fetch; no frameworks. Public endpoints in `public/api/` are thin delegates into repo-root `api/`.
- New unique keys must use the `active_guard` pattern (see migration 033), so archived items can be added again.
- Accounts are created, archived and restored only through `api/person_accounts_lib.php`; payment status always comes from the amounts.
- Keep the API usable by an app: the Telegram mini app and mobile app come next (Adonias, 2026-12-30).
- Church dates come only from `api/church_calendar_lib.php` (a `rule` on the holidays row). Never type a feast's date by hand.
- Students have no email: they sign in with a phone number, and a family can share one (Adonias, 2027-01-02). Never make an email required for a student.
- App design is settled: keep the look of the approved drawings (`/Users/eyoel/vibecoding/guides/gebriel-app-home-screens.html` option B and `gebriel-app-sign-in.html`) for every app screen (Adonias, 2027-01-02).
- School email: contact@mekaneselamss.com.
- 13 grades (Kirkos + 1 to 12), managed in admin > Class Levels. Keep lists like this in the database, not in the page (Adonias, 2027-01-01).
