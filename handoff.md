# Handoff: GebrielSenbetWeb

**Last updated:** 2027-01-02, late evening (phone sign-in is live; the app build starts next)

Older state: `archive/handoff-2026-12.md`, `archive/handoff-archive-2026-07.md`.

## Current state

- **Live site** (deployed 2027-01-02 22:08, commit 491f6dc): audit repairs, church calendar, 13 grades,
  QR attendance. Live database has 001-037 (next number: 038). A full backup from 2027-01-01 sits in the
  cPanel home folder.
- **13 grades** (Kirkos + 1 to 12). The home page reads them from admin > Class Levels, so
  adding or archiving a grade there changes the home page. A grade with classes is protected.
- **QR attendance:** teacher portal > Attendance > "Take attendance with QR". The code changes
  every 30 seconds. Students scan with the phone camera, which opens `/checkin.php`; signing
  in first is fine. "Finish" marks everyone else absent. A mark a teacher made is never replaced.
- **Phone sign-in (live):** login takes a phone or an email. Email is optional for everyone but admins.
  A phone can belong to several people: the password decides, and if two match the page asks for
  the name. Numbers are compared by their last 9 digits (`phone_key()` in
  `api/person_accounts_lib.php`).
- Checks: `scripts/test_behaviour.py` 72/72 on MySQL 9.6 and MariaDB 10.11.20; page sweep clean;
  every file parses on PHP 8.1.34.

## Next up: build the app, all night, without asking

Eyoel, 2027-01-02, going to sleep: "you have the right to pick the best decisions and give me the
most complete version that you can possibly give me until tomorrow morning". He approved the
drawings ("really good designs keep using these designs from now on"), gave the go to use his
signed-in Chrome for cPanel, and will only say **"continue with the app development"**. So: start
at the first unticked step, decide, build, test, commit, tick it here, go on. Screens no longer
wait for an OK. Do not stop to ask; write open questions in the morning page.

**Still his to do, never done for him:** typing passwords (database password, sign-ins), creating
accounts (Telegram bot, Google Play), publishing in a store, archiving the 4 live test accounts
(asked, not answered; he needs them for the QR trial), deleting live data, the admin Reset tool.
No test rows on the live database: test locally.

**Decisions already made**
- App code: new folder `/Users/eyoel/vibecoding/GebrielSenbetApp`, its own git, local only. Not in
  this repo: this one is public and is copied whole to the web host. pnpm, React 19, Vite,
  TypeScript, Capacitor 8, as in `/Users/eyoel/vibecoding/products/mesaria/app` (copy the parts
  needed, never edit Mesaria). App id `com.mekaneselamss.app`, name "Mekane Selam / መካነ ሰላም".
- Look: the drawings `/Users/eyoel/vibecoding/guides/gebriel-app-home-screens.html` (B) and
  `gebriel-app-sign-in.html` in the same folder: colours, fonts, cards, 4-button bottom bar
  (Home, Classes, Library, More), Scan as the big button on Home. Fonts inside the app.
- One app, the role decides what shows: student, teacher, then department head, then parent.
- Sign-in: the app sends phone + password to `api/auth/login.php` and gets its own long-lived key
  (store only a hash, table in migration 038, one row per phone). The key is read once in
  `bootstrap.php` and fills the same session values, so every existing guard keeps working.
  Key requests skip CSRF because no cookie is used; cookie requests keep it. A password change,
  archive or role change must act on keys as it does on sessions. Rate limits stay.
- The app calls the live API over https; for tests the address is a build setting.
- Same web build is also served at `/app/` on the site (no link to it, noindex) for iPhone and
  later Telegram. Any new host in the CSP must be needed and exact.

**Steps** (each: both languages, 360 px screenshots, loading/empty/error/offline states, checks green)
- [ ] 1. API: keys, sign out one phone or all, private library files, student and teacher reads the
      app needs. Add checks to `scripts/test_behaviour.py`, run on MySQL and MariaDB.
- [ ] 2. App shell: sign-in, who-is-it, language, bottom bar, saved copy of the last data offline.
- [ ] 3. Student: Home B, classes and class page (tasks, grades, attendance), scan, notices,
      church calendar, payments, account and password.
- [ ] 4. Library: download, list of saved books, read PDF with no internet.
- [ ] 5. Teacher: classes, student list, attendance (show code, mark by hand, offline then send),
      grades, tasks, files, notices, events. Department heads get their department.
- [ ] 6. Student QR card in the app, printed cards in admin, teacher scans cards.
- [ ] 7. Parent: children, grades, attendance, payments, notices.
- [ ] 8. Mesaria tools: date converter, photos to PDF, document tools.
- [ ] 9. Telegram mini app: code ready and tested; the bot waits for Eyoel (step list for him).
- [ ] 10. Android APK built, installed and tried on the emulator (`mesaria29`, `mesaria35`).
      Copy it to `GebrielSenbetApp/releases/` for him to try. No public link yet.
- [ ] 11. Morning page `/Users/eyoel/vibecoding/guides/gebriel-app-morning.html`: what works, how to
      put it on a phone, what was not tested, what he must do, at most 3 questions.

**Deploy:** his Chrome tab is open on cPanel > Git Version Control. Deploy step 1 early, while it is
signed in. New migrations go in through phpMyAdmin > Import (steps in `instructions.md`). If cPanel
has signed out, do not try to sign in: keep building, and put the deploy on the morning page.

**Android build:** `JAVA_HOME=/opt/homebrew/opt/openjdk@21`,
`ANDROID_HOME=/opt/homebrew/share/android-commandlinetools`; the commands are in Mesaria's
`instructions.md`. Mac disk has about 23 GB free.

**Also waiting on Eyoel:** QR trial with two real phones; the remaining server steps in the private
guide (workspace `guides/`); one agreed Amharic word for attendance (the drawings use ተገኝነት).

## Left to build

- **Phase 4:** registration redesign (capacity, duplicates, name matching; 026 laid the columns).
- **Phase 5:** department-head workspace. **Phase 6:** promotion to next grade, year rollover,
  automatic billing. **Phase 7:** remaining QA and SEO. **Phase 8:** choir, communion, finance.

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
