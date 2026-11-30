# KiddoRewards – Customer Loyalty Rewards System

KiddoRewards is a loyalty programme for a toy factory whose products are sold in boxes.
Every box contains a **unique, single-use QR code**. A customer scans it after buying, earns
points, and exchanges points for rewards. The factory owner manages products, QR codes, rewards,
customers and redemptions from an admin panel.

> Built for **Assignment 2 – Customer Loyalty Rewards System**.
> Supporting documents: [ASSUMPTIONS.md](ASSUMPTIONS.md) · [ARCHITECTURE.md](ARCHITECTURE.md) ·
> [AI_LOG.md](AI_LOG.md) · [TESTING.md](TESTING.md)

## How the three assignment questions are answered

| Question | Answer |
|---|---|
| **How does a customer prove they bought a product?** | Each box carries a QR code that only exists inside sealed packaging. Scanning it while logged in proves possession of the box. |
| **How are fraud and code reuse prevented?** | Tokens are 256-bit random values (not guessable). Only a SHA-256 *hash* is stored. A code can be redeemed **once** – the database row is locked inside a transaction, so even two simultaneous scans produce one winner. Every attempt (success or failure) is logged. Customers must be logged in, and admins can see failed scans. |
| **How does the owner view, manage and monitor rewards?** | The admin panel: dashboard, products, QR batches, customers, rewards and stock, redemption fulfilment, transaction ledger, scan logs, and reports with charts. |

## Features

**Customers**
- Register, log in, edit profile, change password
- Scan a product QR code (works with any phone camera) and earn points
- Points balance, full points history (earned / redeemed / adjusted) with filters
- Browse rewards and redeem them with points (checks points and stock)
- Redemption history with unique redemption codes and status (Pending / Fulfilled / Cancelled)
- Optional child profiles (nickname + age group)

**Administrators**
- Dashboard statistics
- Products: add, edit, activate/deactivate, image upload
- QR management: generate unique QR codes in batches (up to 100), download images
- Customers: search, details, account status, manual points adjustment
- Rewards: add, edit, activate/deactivate, manage stock
- Redemptions: view requests, mark Fulfilled or Cancelled
- Transactions, scan logs (with filters and date ranges)
- Reports: KPIs, charts, top products/customers/rewards, QR batch usage, balance check

**Security**: bcrypt password hashing · prepared statements everywhere · CSRF tokens on every form ·
output escaping · role checks on every page · database transactions with row locking ·
secure session settings · QR images only reachable by admins.


## UI refresh, camera scanning and QR deletion (latest changes)

- **New look** – "Sticker Arcade" theme (cream dotted paper, thick black outlines, tomato/sun/mint/sky colours) for every customer page (`assets/css/style.css`, `assets/js/kiddo.js`): animated
  gradient hero, count-up numbers, progress bars, 3D tilt cards, confetti, friendly confirm pop-ups and a mobile
  bottom bar with a big floating **Scan** button. Sign in / sign up (`assets/css/auth.css`) and the admin panel
  (`assets/css/admin.css`) were restyled to match.
- **Scan button after login** – the home page (`customer/dashboard.php`) has a large *Scan a QR code* button,
  the top bar has *Scan QR*, and the mobile bottom bar has a centre Scan button.
- **In-app camera scanner** – `customer/scan.php` opens the phone camera, reads the QR and sends the customer to
  the claim page. Fallbacks: take/choose a photo, or paste the link.
- **Phone camera app flow** – scanning a printed code with the normal camera app opens `scan.php`. A logged-out
  customer is sent to **Sign in** (with a *Sign up* link), then lands on the claim screen and presses **Claim**.
- **Delete QR codes (admin)** – `admin/qr-management.php`: delete one code, delete selected codes, or delete all
  unused codes (optionally one batch). Filters by status/batch, click a QR to enlarge/print it.
  Deleting removes the code (it can no longer be scanned) and its image. Points already earned are kept.

> **Camera needs HTTPS.** Browsers only allow live camera access on `https://` pages or `localhost`. When testing
> from a phone over `http://192.168.x.x`, use the phone's normal camera app or the *Take / choose a photo* option.
> On a hosted HTTPS site the live scanner works everywhere. Set `APP_URL` in `.env` to the address phones can open.

## Technology stack

PHP 8.1+ · MySQL / MariaDB (PDO) · Bootstrap 5 · vanilla JavaScript · Chart.js (reports) ·
[endroid/qr-code](https://github.com/endroid/qr-code) 5.1 (QR image generation, via Composer) ·
runs on Apache (XAMPP).

## Folder structure

```
customer-loyalty-system/
├── admin/                 Admin pages (dashboard, products, qr-management, customers,
│                          rewards, redemptions, transactions, scan-logs, reports, qr-image)
├── customer/              Customer pages (dashboard, rewards, points-history,
│                          redemption-history, profile, children)
├── includes/              Reusable parts: admin-sidebar, admin-header/footer,
│                          customer-navbar, auth, csrf, helpers
├── config/                bootstrap (sessions + includes), database connection, .env loader
├── assets/                css, js, reward images
├── uploads/               product images, reward images, generated QR images (private)
├── database/schema.sql    Clean demo database (structure + products + rewards + 2 demo accounts)
├── tests/                 Automated test suite + last recorded run
├── vendor/                Composer packages (QR library)
├── scan.php               Public QR scan endpoint (login required)
├── login.php register.php logout.php index.php
└── .env.example           Settings template (placeholders only)
```

## Installation (XAMPP on Windows)

1. **Install XAMPP** (PHP 8.1 or newer) and start **Apache** and **MySQL** in the XAMPP Control Panel.
   PHP extensions `pdo_mysql`, `mbstring`, `fileinfo` and `gd` must be enabled
   (they are by default; `gd` is needed for QR images – in `php.ini` make sure `extension=gd` has no `;` in front).
2. **Copy the project** folder to `C:\xampp\htdocs\customer-loyalty-system`.
3. **Import the database**
   - Open <http://localhost/phpmyadmin> → **Import** → choose `database/schema.sql` → **Go**.
     (It creates the `customer_loyalty_db` database.)
   - *Already have your own database?* Keep using it – the application uses the same tables and needs
     **no migration**. Skip this step.
4. **Settings (optional).** The defaults match a standard XAMPP install (`root`, no password).
   To change them, copy `.env.example` to `.env` and edit it.
5. **Open the app:** <http://localhost/customer-loyalty-system/>

If the QR library is missing (`vendor/` folder absent), run `composer install` inside the project folder.

### Testing QR scanning with a real phone
QR codes contain the web address of the app, so the phone must be able to open it.
1. Connect the PC and phone to the same Wi-Fi. Find the PC's IP (`ipconfig` → IPv4 Address, e.g. `192.168.1.50`).
2. In `.env` set `APP_URL=http://192.168.1.50/customer-loyalty-system`.
3. Allow Apache through the Windows firewall if asked.
4. **Generate new QR codes** after changing `APP_URL` – existing codes keep the address they were created with.

## Logging in

| Role | Email | Password |
|---|---|---|
| Admin | `admin@kiddorewards.com` | Demo database: `Admin@12345` – **change it**. With your own database, use your own admin password. |
| Customer | `demo@kiddorewards.com` | Demo database: `Customer@12345`. Or register a new account on the Sign-up page. |

These demo credentials exist only in `database/schema.sql`, which contains no real people.
Real passwords are never stored in this repository – the database stores bcrypt hashes only.

## Quick demo walkthrough
1. Log in as **admin** → *QR Management* → pick a product → generate a few codes → download one image.
2. Log in as a **customer** (another browser/incognito) → open the QR link (or scan the image with a phone) → points are added.
3. Scan the same code again → refused. Check *Scan Logs* as admin.
4. Customer → *Rewards* → redeem → note the redemption code.
5. Admin → *Redemptions* → mark **Fulfilled**. See *Reports* for the charts.

## Running the automated tests
See [TESTING.md](TESTING.md). Short version (use a **copy** of the database):
```
python tests/http_tests.py      # needs BASE_URL and TEST_ADMIN_PASSWORD – see the file header
```

## Screenshots
Add your own screenshots to `docs/screenshots/` and link them here.

| Page | Screenshot |
|---|---|
| Login | _placeholder – `docs/screenshots/login.png`_ |
| Customer dashboard | _placeholder – `docs/screenshots/customer-dashboard.png`_ |
| QR scan result | _placeholder – `docs/screenshots/scan.png`_ |
| Rewards | _placeholder – `docs/screenshots/rewards.png`_ |
| Admin dashboard | _placeholder – `docs/screenshots/admin-dashboard.png`_ |
| QR management | _placeholder – `docs/screenshots/qr-management.png`_ |
| Redemptions | _placeholder – `docs/screenshots/redemptions.png`_ |
| Reports | _placeholder – `docs/screenshots/reports.png`_ |

## Deployment
Not deployed yet. **Deployed link:** _none_ (add it here if you host the project).
To host it: use any PHP 8.1+ / MySQL host with HTTPS, import `database/schema.sql`, create a `.env`
with the database credentials and `APP_URL=https://your-domain`, and make sure Apache honours `.htaccess`
files (they protect `uploads/qr-codes/`, `config/`, `.env` and the SQL files).

## Known limitations
Cancelling a redemption does not refund points or restore stock (postponed by design); there is no
password-reset email; scan attempts are logged but not rate-limited. Details in [ASSUMPTIONS.md](ASSUMPTIONS.md).
