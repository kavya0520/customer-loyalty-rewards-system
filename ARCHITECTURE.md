# Architecture

## 1. Technology choices and reasons

| Choice | Why |
|---|---|
| **PHP 8.1+ (no framework)** | Already used by the project; runs on any cheap host and on XAMPP; small enough to read and explain completely. |
| **MySQL / MariaDB with InnoDB** | Relational data (customers ↔ codes ↔ rewards) with foreign keys. InnoDB gives **transactions and row-level locks**, which the fraud protection relies on. |
| **PDO + prepared statements** | Prevents SQL injection; consistent error handling via exceptions. |
| **Bootstrap 5 + small custom CSS** | Responsive, familiar, quick to make consistent. Brand colours are in `assets/css/`. |
| **Chart.js** | Lightweight charts for the reports page. |
| **endroid/qr-code (Composer)** | Reliable QR image generation without writing an encoder. |
| **Server-side sessions** | Simple and safe for a single-server app; cookies are `HttpOnly`, `SameSite=Lax`, and `Secure` on HTTPS. |
| **`.env` file (tiny loader)** | Keeps settings and secrets out of the code and out of Git. |

## 2. System architecture

```mermaid
flowchart LR
    subgraph Clients
        C[Customer browser / phone camera]
        A[Admin browser]
    end

    subgraph Web["Apache + PHP application"]
        direction TB
        P1[Public pages<br/>login, register, scan.php]
        P2[Customer pages<br/>dashboard, rewards, history, profile, children]
        P3[Admin pages<br/>products, QR, customers, rewards,<br/>redemptions, transactions, logs, reports]
        INC[includes/<br/>auth · csrf · helpers · navbar · sidebar]
        CFG[config/<br/>bootstrap · database · env]
        FS[(uploads/<br/>product, reward images<br/>qr-codes PRIVATE)]
    end

    DB[(MySQL / MariaDB<br/>customer_loyalty_db)]

    C --> P1
    C --> P2
    A --> P3
    P1 & P2 & P3 --> INC --> CFG --> DB
    P3 --> FS
```

Every request passes through `config/bootstrap.php`, which starts a hardened session, connects to the
database and loads the security helpers. Each page then calls `requireCustomer()` or `requireAdmin()`.
Folders that must never be served directly (`uploads/qr-codes`, `config`, `includes`, `vendor`, `database`,
`tests`) are protected by `.htaccess`.

## 3. Database

```mermaid
erDiagram
    users ||--o{ child_profiles : "has"
    users ||--o{ point_transactions : "earns/spends"
    users ||--o{ redemptions : "requests"
    users ||--o{ scan_logs : "attempts"
    users |o--o{ qr_codes : "redeemed_by"
    products ||--o{ qr_codes : "has many codes"
    qr_codes |o--o{ point_transactions : "earned from"
    qr_codes |o--o{ scan_logs : "scanned"
    rewards ||--o{ redemptions : "redeemed as"

    users {
        int id PK
        string email UK
        string password "bcrypt hash"
        enum role "admin | customer"
        int points_balance
        bool is_active
    }
    products {
        int id PK
        string name
        int points_per_product
        bool is_active
    }
    qr_codes {
        int id PK
        char token_hash UK "SHA-256 of secret token"
        int product_id FK
        string batch_number
        enum status "unused | redeemed"
        int redeemed_by FK
        datetime redeemed_at
    }
    point_transactions {
        int id PK
        int user_id FK
        enum type "earned | redeemed | adjustment"
        int points
        int qr_code_id FK
    }
    rewards {
        int id PK
        string name
        int points_required
        int stock
        bool is_active
    }
    redemptions {
        int id PK
        int user_id FK
        int reward_id FK
        int points_used
        string redemption_code UK
        enum status "pending | fulfilled | cancelled"
    }
    scan_logs {
        int id PK
        int user_id FK
        int qr_code_id FK
        enum status "success | failed"
        string message
        string ip_address
    }
    child_profiles {
        int id PK
        int parent_id FK
        string display_name
        string age_group
    }
```

Key points
- `users.points_balance` is a stored running total; `point_transactions` is the audit ledger. For every customer, **balance = earned − redeemed + adjustments** (adjustments are signed). The admin *Reports → Balance check* panel verifies this.
- `qr_codes.token_hash` and `redemptions.redemption_code` are `UNIQUE` – the database itself rejects duplicates.
- Deleting is avoided: products with QR codes cannot be deleted (foreign key); rewards are deactivated, not deleted.

## 4. QR verification workflow

```mermaid
sequenceDiagram
    actor U as Customer
    participant S as scan.php
    participant DB as Database

    U->>S: Opens QR link (?token=…)
    alt not logged in
        S-->>U: Redirect to login, then back to the scan
    end
    S->>S: Token must be exactly 64 lowercase hex chars
    U->>S: Presses "Claim points" (POST + CSRF token)
    S->>DB: BEGIN
    S->>DB: SELECT … WHERE token_hash = SHA256(token) FOR UPDATE
    alt token unknown
        S->>DB: log failed scan (not found)
    else already redeemed
        S->>DB: log failed scan (already redeemed)
    else product inactive
        S->>DB: log failed scan (inactive)
    else valid
        S->>DB: UPDATE qr_codes SET status='redeemed', redeemed_by, redeemed_at WHERE status='unused'
        S->>DB: UPDATE users SET points_balance = points_balance + N
        S->>DB: INSERT point_transactions (earned, qr_code_id)
        S->>DB: INSERT scan_logs (success)
    end
    S->>DB: COMMIT (ROLLBACK on any error)
    S-->>U: Result message
```

Why this is safe: the row lock means a second simultaneous scan waits, then sees `redeemed` and fails.
The `UPDATE … WHERE status='unused'` is a second guard. Points, QR status, ledger and log commit **together or not at all**.

## 5. Points earning and redemption workflows

**Earning** – scan a valid, unused QR code → customer receives the product's points (workflow above).

**Redemption**

```mermaid
flowchart TD
    A[Customer clicks Redeem] --> B{CSRF token valid<br/>and logged-in customer?}
    B -- no --> X[Rejected 403 / redirect]
    B -- yes --> C[BEGIN transaction]
    C --> D[Lock customer row and reward row]
    D --> E{Reward active<br/>and in stock?}
    E -- no --> R[ROLLBACK + message]
    E -- yes --> F{Balance ≥ points required?}
    F -- no --> R
    F -- yes --> G[points_balance − cost<br/>stock − 1]
    G --> H[Create redemption: unique KIDDO- code, status pending]
    H --> I[Write redeemed transaction]
    I --> J[COMMIT]
    J --> K[Customer sees the code]
    K --> L[Admin hands over the item and marks Fulfilled or Cancelled]
```

Cancelling currently changes only the status (no refund / stock restoration – postponed by design, see ASSUMPTIONS.md #11).

## 6. Security measures

| Threat | Protection |
|---|---|
| Guessing / enumerating codes | 256-bit random tokens; only hashes stored |
| Reusing a code, even simultaneously | Single-use status + transaction + row lock |
| Stealing codes from image files | `uploads/qr-codes` blocked; admin-only image endpoint |
| SQL injection | Prepared statements only |
| Cross-site scripting | `escape()` on all output |
| Cross-site request forgery | CSRF token on every POST form (checked with `hash_equals`) |
| Privilege escalation | `requireAdmin()` / `requireCustomer()` on every page; role stored server-side |
| Session fixation | `session_regenerate_id` on login and password change; strict-mode cookies |
| Password theft | bcrypt (`password_hash`), never logged or displayed |
| Negative balances / stock | Checked in code under lock; stock update guarded with `stock > 0` |
| Secret leakage | `.env` and database dumps excluded from Git and blocked by `.htaccess` |
