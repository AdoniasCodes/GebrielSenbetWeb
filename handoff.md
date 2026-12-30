# Handoff: GebrielSenbetWeb

**Last updated:** 2026-12-30 (full audit and repair; waiting for deploy + database update)

Older state: `archive/handoff-2026-12.md`, `archive/handoff-archive-2026-07.md`.

## Current state

- Full audit done on 2026-12-30. Accounts, grades, payments, attendance, terms, departments,
  events and notices were repaired. Admin pages now work on a phone.
- Checks on the final code: `scripts/test_behaviour.py` 49/49 on MySQL 9.6 and MariaDB
  10.11.20; 37 pages load clean on desktop and phone; every file parses on PHP 8.1.34.
- Migrations 001-033 were rehearsed on MariaDB, both from empty and with data at 032.
- **Not on the live site yet.** Live has 001-032 (its notices already carry the 032
  fields). 033 is new and must run straight after the deploy.

## Next up

1. Eyoel: back up, deploy, then admin > Settings > "Update database" (steps in
   `instructions.md`). Expect "(+1)", which is 033.
2. Smoke test live: sign in as each role, open the public notices, save one payment.

## Left to build

- **Phase 4:** registration redesign (capacity, duplicates, name matching; 026 laid the columns).
- **Phase 5:** department-head workspace. **Phase 6:** promotion to next grade, year rollover,
  automatic billing. **Phase 7:** remaining QA and SEO. **Phase 8:** choir, communion, finance.
- **Apps phase (asked for 2026-12-30):** Orthodox calendar with fasts and feasts across the
  system, QR attendance, offline library, Telegram mini app, mobile app, Mesaria tools
  (Ethiopian dates, image to PDF, documents).

## Known limits

- Holidays are fixed dates typed by hand. The calendar phase replaces them.
- Payments keep one running total: no receipts or payment history.
- No email reset for a forgotten password; the office resets it in admin > People.
- Tailwind loads from a CDN.
- The FTP GitHub Action fails on every push. Deploys are manual, so it has no effect.
- `tiktok_latest` needs links pasted in admin > Videos.

## Open questions for Eyoel

- The database has 11 grades but the landing page advertises 13. Which is right?
- The footer still shows an email address on the old host. What is the school's real one?
- Blueprint Q4 (capacity counts accepted only) and Q5 (pass mark per grade, department can
  override): going with these defaults unless told otherwise.

## Key locations

- Accounts: `api/person_accounts_lib.php`. Attendance: `api/attendance_lib.php`. Grades:
  `api/grades_lib.php`. Events: `api/events_lib.php`. Session checks: `src/Session.php`.
- Admin layout and phone menu: `public/admin/_partials/`. Error box and password change:
  `public/assets/js/account.js`. Ethiopian dates: `public/assets/js/ec-date.js`.
- Plans: `SYSTEM_AUDIT_AND_BLUEPRINT.md`, `PHASE2_PLAN.md`, `DEVELOPER_HANDOVER.md`.
- Test logins are local only: `TESTER_LOGINS.md`, `DEMO_LOGINS.local.md` (both gitignored).
