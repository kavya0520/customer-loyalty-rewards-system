# Testing

Two kinds of testing were done. Only results that were **actually observed** are recorded as results.
Anything not yet verified is labelled **NOT YET TESTED** so it can be completed by the project owner.

## 1. Automated test suite

File: `tests/http_tests.py` (Python 3, standard library only). It behaves like a browser against the running
site and inspects the database after each step. It also sends **parallel requests** to test race conditions.

**Safety:** it creates only rows tagged `TEST-<random id>` and deletes exactly those at the end; it does not
modify existing records (it checks this at the end of the run). Even so, run it against a **copy** of your data.

**Run it (Windows / XAMPP, PowerShell):**
```powershell
$env:BASE_URL="http://localhost/customer-loyalty-system"
$env:TEST_ADMIN_PASSWORD="your-admin-password"
$env:MYSQL_BIN="C:\xampp\mysql\bin\mysql.exe"
python tests\http_tests.py
```
Optional: `DB_NAME`, `DB_USER`, `DB_PASS`, `TEST_ADMIN_EMAIL`, `PROJECT_DIR` (see the file header).

**Recorded run** (`tests/last-run-output.txt`) – performed by Claude in a sandbox
(PHP 8.3 built-in server with 8 workers + MariaDB 10.11):

> **87 passed, 0 failed** on a fresh import of the owner's original database export, and **87 passed, 0 failed** on a
> fresh database built from `database/schema.sql`. The PHP error log contained no warnings, notices or errors.
>
> **Existing data check:** on the owner's original export, a dump of *every row of every table* and a checksum of the six
> existing QR image files and all product images were taken before the run and after it (after test data was removed):
> **0 differences.**
>
> ⚠ **NOT YET RUN on the owner's XAMPP installation.** Please run it there and paste your result below.

My run on XAMPP: _date: ____ · result: ____ passed / ____ failed_

## 2. Test plan and results

"Actual" is filled in only where the check was executed in the sandbox run above (**PASS** = observed result matched expected).

### Registration and login
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-01 | Register with valid details | Account created | PASS |
| T-02 | Register with bad email / short or mismatched password / bad phone | Rejected, no account | PASS |
| T-03 | Register with an existing email | Rejected | PASS |
| T-04 | Password storage | bcrypt hash (`$2y$`), not plain text | PASS |
| T-05 | Log in with correct credentials | Reaches customer dashboard | PASS |
| T-06 | Wrong password / unknown email | Not logged in | PASS |
| T-07 | SQL injection text in login form | Not logged in, no server error | PASS |
| T-08 | Login POST without CSRF token | 403 | PASS |
| T-09 | Session ID after login | Changes | PASS |
| T-10 | Deactivated account | Cannot log in; existing session is sent away | PASS |

### Authorization
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-11 | Anonymous → any admin or customer page | Redirect to login | PASS |
| T-12 | Customer → every admin page | 403 | PASS |
| T-13 | Admin → customer-only pages | 403 | PASS |
| T-14 | Customer POSTs an admin action (points adjustment, fulfil redemption) | 403, data unchanged | PASS |
| T-15 | Customer opens `admin/qr-image.php` | 403 | PASS |
| T-16 | `test-connection.php` as customer / anonymous | 403 | PASS |

### QR generation
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-17 | Admin generates 3 codes | 3 rows, all `unused`, 64-char hashes, all different | PASS |
| T-18 | Image files | Created on disk; admin can view via protected endpoint (PNG) | PASS |
| T-19 | Quantity 0, 101, or text | Rejected, nothing created | PASS |
| T-20 | `token_hash` uniqueness | UNIQUE index exists | PASS |

### Scanning, repeat scans, points
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-21 | Scan while logged out | Redirect to login | PASS |
| T-22 | Valid scan | +product points; QR `redeemed` with user and time; one `earned` transaction; success logged | PASS |
| T-23 | Same customer scans again | Refused, no extra points, failure logged | PASS |
| T-24 | Another customer scans the used code | Refused, owner unchanged | PASS |
| T-25 | Malformed tokens (short, UPPERCASE, SQL text, array) and unknown valid-format token | No server error, no points, logged as failed | PASS |
| T-26 | Scan POST without CSRF token | 403 | PASS |
| T-27 | Code for an inactive product | No points, code stays `unused` | PASS |
| T-28 | **Race:** two customers scan the same code simultaneously (5 rounds) | Exactly one wins each round | PASS |
| T-29 | **Race:** same customer double-submits | Points awarded once | PASS |
| T-30 | Balance equals earned − redeemed ± adjustments | Equal | PASS |
| T-31 | Points history page, filter, privacy | Shows own entries; filter works; others' entries not visible | PASS |

### Rewards and redemption
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-32 | Insufficient points | Refused, nothing changes | PASS |
| T-33 | Out-of-stock reward | Refused | PASS |
| T-34 | Inactive reward | Refused | PASS |
| T-35 | Non-existent / negative / non-numeric reward id | Rejected safely | PASS |
| T-36 | Redeem without CSRF token | 403 | PASS |
| T-37 | Successful redemption | `pending` redemption, `KIDDO-XXXXXXXXXXXX` code, points deducted, stock −1, `redeemed` transaction | PASS |
| T-38 | Redemption history | Shows code and status; other customers cannot see it | PASS |
| T-39 | **Race:** two simultaneous redemptions with points for one | One succeeds; balance not negative | PASS |
| T-40 | **Race:** last item in stock, two customers | One wins; stock not negative | PASS |
| T-41 | Redemption codes | All unique | PASS |

### Admin
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-42 | Invalid status value | Rejected | PASS |
| T-43 | Mark pending redemption Fulfilled | Status `fulfilled` | PASS |
| T-44 | Change an already processed redemption | Refused | PASS |
| T-45 | Cancel a pending redemption | `cancelled`; **no refund, no stock restore** (intentional) | PASS |
| T-46 | Points adjustment that would go negative | Refused | PASS |
| T-47 | Valid points adjustment | Balance changes; `adjustment` transaction recorded | PASS |
| T-48 | Reward form: negative points / stock; stock below zero | Rejected | PASS |
| T-49 | Deactivate a reward | `is_active = 0` | PASS |
| T-50 | Transactions, scan logs, reports pages | Load without errors | PASS |

### Invalid input and security
| ID | Test | Expected | Actual |
|---|---|---|---|
| T-51 | SQL-injection strings in search / filter / id parameters | No server error; searches treat the text as plain text | PASS |
| T-52 | Invalid date filter | Ignored safely | PASS |
| T-53 | `<script>` in a customer name | Escaped on every admin page and the customer's own pages | PASS |
| T-54 | HTML in a reward name | Escaped on the customer rewards page | PASS |
| T-55 | Data integrity after the run | No negative balances/stock; each redeemed QR has exactly one earning transaction; pre-existing records unchanged | PASS |

## 3. Checks performed outside the automated suite

| Check | Result |
|---|---|
| PHP syntax check (`php -l`) on every PHP file | PASS – no errors |
| Link and asset crawl of all admin and customer pages (60 unique local links/images/scripts) | PASS – 0 broken |
| Responsive layout: 18 pages × 3 widths (390 px, 820 px, 1366 px) in a headless browser | No page scrolls sideways at any width (54 combinations). Issues found and fixed earlier (mobile menu overlap, off-screen action buttons). Screenshots were visually reviewed for a sample of pages, not every combination. |
| Clean install from `database/schema.sql` | PASS – full suite 87/87 |
| Environment-variable / `.env` loader | PASS (manual check) |

## 4. NOT YET TESTED (please complete)

| Item | How to test |
|---|---|
| Running on XAMPP / Windows | Follow the README, run the suite, record the result above |
| Scanning with a real phone camera | Set `APP_URL` to your LAN IP, generate a code, scan the downloaded image |
| `.htaccess` protection | While logged out open `http://localhost/customer-loyalty-system/uploads/qr-codes/1.png`, `/.env`, `/database/schema.sql` → each should be **Forbidden** (my test server ignores `.htaccess`) |
| Image upload with a real JPG/PNG/WEBP in the browser | Add a reward with an image; try uploading a `.php` or `.txt` file (should be rejected) |
| Visual check of all pages on a real phone | Open every page on your phone |
