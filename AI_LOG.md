# AI Log

> **How to read this log.** Every entry below is a **real interaction from the Claude conversation used to
> complete this project** (audit → admin pages → customer pages → UI → security/testing → documentation).
> Prompts are summarised in my own words; the full conversation is the evidence.
> **Not included:** the earlier AI sessions in which the original application was first built – the AI that wrote
> this log has no record of them. Add those to the end under *"Entries to add (original build)"*; do not invent them.
>
> Status key: ✅ verified in this session (tool output or screenshots exist) · 🔎 owner should double-check before the demo.

---

## 1. Project brief and working rules  ✅
**Prompt (summary):** "Act as a senior PHP developer, UI/UX designer, database engineer and tester. Develop a complete KiddoRewards Customer Loyalty System using PHP, MySQL, HTML, CSS and JavaScript. Build the customer and admin modules, product management, child profiles, QR-based purchases, loyalty points, rewards and redemption features. Ensure a modern responsive interface, secure authentication, proper database management and thorough testing. Work step by step, maintain data integrity, and explain any risky changes before proceeding."

**What the AI did:** Unpacked the ZIP, linted every PHP file, read the scan/redemption/auth code, and produced an audit
(working, empty files, problems). Reported that the ZIP's SQL was older than the supplied export (no `child_profiles`,
missing product columns) and treated the newer export as the source of truth. Waited for "Go" before changing files.

**Outcome / lesson:** A precise brief with explicit "don't" rules kept the AI from rewriting working code. The audit-first
phase surfaced the stale SQL early.

---

## 2. Audit follow-up: time-zone claim  ❌ AI MISTAKE #1  ✅
**What went wrong:** In the audit the AI said stored times were inconsistent (`qr_codes.redeemed_at` showed 17:51 while a
`timestamp` column showed 12:21) and that the app would need a fix to display them consistently.

**How it was noticed:** While building the new admin pages the AI checked how the pages actually read these values. The
application connects with the server's own time zone for both columns, so they display consistently in the app. The gap only
appears in the phpMyAdmin export, whose header sets `time_zone = "+00:00"`.

**Fix:** The claim was withdrawn in the next progress report; no code change was needed.
**Lesson:** An AI reading a dump file can mistake an export artefact for an application bug – verify against the running code.

---

## 3. Phase 2 – "Go": admin sidebar and missing admin pages  ✅
**Prompt:** "Go" (after the audit), approving the plan: shared `includes/admin-sidebar.php`, and new Customers, Rewards,
Transactions, Scan Logs and Reports pages.

**What the AI did:** Created the sidebar (auto-highlights the current page), header/footer includes, helper functions, and five
pages with search, filters, pagination, validation, CSRF and transactions for any multi-table change.

**Mistakes found (AI MISTAKE #2, minor):**
- Re-reading its own `customers.php` before running it, the AI noticed it had left a meaningless `dummy` column in an SQL
  query – removed before testing.
- The first smoke test died with "Call to undefined function mb_…()" (a PHP multibyte function). Cause: the *sandbox* PHP lacked `mbstring`, not
  the project; XAMPP enables it by default. The AI installed the extension to mirror XAMPP and listed the requirement in the README.

**Outcome:** All 15 admin page views loaded without PHP errors; write actions tested (points adjustment guard, stock guard, CSRF, access control).

---

## 4. Phase 3 – customer pages and navbar  ✅
**Prompt:** "Continue" → complete customer pages and navigation.

**What the AI did:** Rewrote the customer dashboard (the original showed the points card twice with broken nesting), added
`profile.php` (edit details, change password with current-password check) and `children.php`, and swapped the inline navbars for one
reusable `customer-navbar.php`. It decided *not* to change product deletion (the database foreign key already blocks deleting products
with QR codes) and only improved the message.

**Verification:** Tests for wrong current password, mismatched/short new password, XSS in a child's name, one customer trying to delete
another's child profile (blocked), missing CSRF token (403).

---

## 5. Phase 4 – UI review with screenshots  ❌ AI MISTAKE #3  ✅
**Prompt:** "Continue" → UI/UX polish and responsive checks.

**What went wrong:** The AI's own Phase 2 tables put the Edit / Deactivate / Fulfil / Cancel buttons in the last column, which scrolled
off-screen on phones – the actions were unreachable. The mobile "Menu" button also overlapped the page title.

**How it was noticed:** The AI took headless-browser screenshots at 390 / 820 / 1366 px and looked at them (a script-only
"no horizontal overflow" check had passed, so it would not have caught this).

**Fix:** Rewards and Redemptions tables become stacked cards on phones; top bar spacing fixed; Bootstrap blue replaced by the
project's purple; a dead "Forgot Password?" link removed.
**Lesson:** Automated checks can pass while the layout is still unusable – look at the screen.

---

## 6. Phase 5 – security review of existing code: public QR images  ✅
**Prompt:** "Continue" → security and workflow testing.

**What the AI found:** While designing the scan tests it checked where QR images are stored: `uploads/qr-codes/1.png`, `2.png`, … were
directly downloadable without login, and each image contains the secret token – so a stranger could take unused codes before the real buyer.
It also found the QR web address hard-coded to a LAN IP.

**Fix (explained before/while applying; no data changed):** Block the folder with `.htaccess`, serve images only through
`admin/qr-image.php` (admin-only), read the QR base address from `.env`/request. 🔎 Verify the block on Apache (my test server ignores `.htaccess`) – see TESTING.md §4.

---

## 7. Writing the automated tests  ❌ AI MISTAKES #4 and #5  ✅
**Prompt:** Part of Phase 5: "test QR scan, repeat scans, redemption, insufficient points, out of stock, security, and race conditions; record only real results."

**Mistake #4:** The first run crashed: the test inserted rows and asked for `LAST_INSERT_ID()` in a *separate* database connection,
which always returns 0 → every foreign key failed. **Noticed:** the run printed the MySQL foreign-key error with product id `0`. **Fixed:** run the INSERT and the ID lookup in the same connection.

**Mistake #5:** Several early checks were written so they would pass even when nothing happened (for example "every generated QR code
is unique" passes on an empty list), and one used `... or True`. **Noticed:** reviewing the checks after the first run. **Fixed:**
each check now requires real data, and the quantity-limit test compares row counts before/after.

---

## 8. A race-condition test that "failed"  ❌ MISTAKE #6 (test, not app)  ✅
**What happened:** After the fixes, 86/87 passed; the 5-round "two customers scan the same QR" test showed 1/5 correct.

**Investigation:** Instead of editing the app, the AI checked the test. It registered customers "R1" and "R2" with the **same email every
round**, so from round 2 the balances included points from earlier rounds and the arithmetic check failed. The app's data was correct.
**Fix:** fresh customers each round → 5/5, then 87/87 (also on a fresh database built from `schema.sql`).
**Lesson:** When a test fails, decide whether the code or the test is wrong *before* changing anything.

---

## 9. Protecting real customer data in a public repository  ✅ 🔎
**Prompt:** Phase 6 documentation request (README, schema, public GitHub requirement).

**What the AI did:** Noticed the ZIP's `database/` folder held a dump with real names, e-mails, phone numbers and password hashes, and the
assignment requires a **public** repository. It created `database/schema.sql` (same structure as the latest export + products + rewards +
two clearly fake demo accounts), moved the old dump to `database/private/` (git-ignored, web-blocked), and documented this in ASSUMPTIONS.md #27.
🔎 Owner: confirm `database/private/` never gets committed, and change the demo passwords if you deploy.

---

## 10. Final verification: the AI's test cleanup deleted real files  ❌ AI MISTAKE #7  ✅
**Prompt:** "Continue" → Phase 7, final verification and ZIP.

**What went wrong:** To prove a clean install works, the AI ran the test suite on a *fresh* database. A fresh database numbers QR codes
from 1 again, so the suite's cleanup step deleted `uploads/qr-codes/1.png … 6.png` – the owner's real QR images – because it removed
image files by QR id. (The generator would also have overwritten them.)

**How it was noticed:** While preparing the file list, the AI compared the working folder with a fresh extraction of the original ZIP and saw
the six images listed as "only in original". It did not assume this was intended.

**Fix:** Restored the six files from the original ZIP and confirmed they were byte-identical (checksums). Changed the test suite so it
(1) **skips** QR-generation tests if image files with the next ids already exist, and (2) deletes only image files it generated itself.
Then re-ran everything against the original export with before/after snapshots of every table row and every image: 0 differences.
**Lesson:** A cleanup routine is code that deletes things – test it as carefully as the feature, and always diff against the original.

---

## Entries to add (original build)  🔎
Add 1–3 real examples from the sessions where you first built KiddoRewards (e.g. the QR scan or redemption logic), using this template.
Do not add anything that did not happen.

| Field | Your text |
|---|---|
| Prompt you gave | |
| What the AI produced | |
| Was it wrong? How did you notice? | |
| How you fixed it | |
