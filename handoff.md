# Handoff: GebrielSenbetWeb

**Last updated:** 2027-01-02 (phone sign-in built and pushed, waiting for a cPanel sign-in to deploy)

Older state: `archive/handoff-2026-12.md`, `archive/handoff-archive-2026-07.md`.

## Current state

- **Live site** (deployed 2027-01-01): audit repairs, church calendar, 13 grades,
  QR attendance. Live database has 001-036. A full backup from that morning sits in the
  cPanel home folder.
- **13 grades** (Kirkos + 1 to 12). The home page reads them from admin > Class Levels, so
  adding or archiving a grade there changes the home page. A grade with classes is protected.
- **QR attendance:** teacher portal > Attendance > "Take attendance with QR". The code changes
  every 30 seconds. Students scan with the phone camera, which opens `/checkin.php`; signing
  in first is fine. "Finish" marks everyone else absent. A mark a teacher made is never replaced.
- **Phone sign-in (pushed 2027-01-02, NOT live yet):** needs a cPanel deploy, then migration 037.
  Login takes a phone or an email. Email is optional for everyone but admins.
  A phone can belong to several people: the password decides, and if two match the page asks for
  the name. Numbers are compared by their last 9 digits (`phone_key()` in
  `api/person_accounts_lib.php`).
- Checks: `scripts/test_behaviour.py` 72/72 on MySQL 9.6 and MariaDB 10.11.20; page sweep clean;
  every file parses on PHP 8.1.34.

## Next up

1. Eyoel: try QR attendance once with two real phones on the live site.
2. App, step 1 of the plan: Eyoel picked home screen **B (classes first)** and **phone sign-in**
   (students have no email). Waiting for an OK on the sign-in screen:
   `/Users/eyoel/vibecoding/guides/gebriel-app-sign-in.html`. Next drawing: the class page.
   One screen at a time, no app code yet. Attendance is worded differently in Amharic on the
   student and teacher pages: agree on one word.
3. Remaining server steps are in the private guide (workspace `guides/`).

## Left to build

- **Phase 4:** registration redesign (capacity, duplicates, name matching; 026 laid the columns).
- **Phase 5:** department-head workspace. **Phase 6:** promotion to next grade, year rollover,
  automatic billing. **Phase 7:** remaining QA and SEO. **Phase 8:** choir, communion, finance.
- **Apps phase (asked for 2026-12-30), in this order:** offline library (next),
  Telegram mini app, mobile app. Mesaria tools (Ethiopian dates, image to PDF, documents)
  go in along the way.

## Known limits

- Calendar: Meskel and Timket follow the Ethiopian date, so the year after a leap year they
  land one day after the public holiday.
- QR attendance needs a phone whose camera reads QR codes, and internet. Others are marked by hand.
- If a teacher closes the QR screen without Finish or Save, people who did not scan get no mark that day.
- Payments keep one running total: no receipts or payment history.
- No email reset for a forgotten password; the office resets it in admin > People.
- Tailwind loads from a CDN.
- `tiktok_latest` needs links pasted in admin > Videos.

## Open questions for Eyoel

- Blueprint Q4 (capacity counts accepted only) and Q5 (pass mark per grade, department can
  override): going with these defaults unless told otherwise.

## Key locations

- Accounts: `api/person_accounts_lib.php`. Attendance: `api/attendance_lib.php`; QR:
  `api/teacher/attendance/qr.php`, `api/checkin/index.php`. Grades:
  `api/grades_lib.php`. Events: `api/events_lib.php`. Feasts and fasts:
  `api/church_calendar_lib.php`, drawn by `public/assets/js/church-calendar.js`. Session checks: `src/Session.php`.
- Admin layout and phone menu: `public/admin/_partials/`. Error box and password change:
  `public/assets/js/account.js`. Ethiopian dates: `public/assets/js/ec-date.js`.
- Plans: `SYSTEM_AUDIT_AND_BLUEPRINT.md`, `PHASE2_PLAN.md`, `DEVELOPER_HANDOVER.md`.
- Test logins are local only: `TESTER_LOGINS.md`, `DEMO_LOGINS.local.md` (both gitignored).
