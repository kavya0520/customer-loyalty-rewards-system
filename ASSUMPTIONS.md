# Assumptions

The brief leaves many details open. Each gap, the choice made, and the reason are listed here.

## Business

| # | Gap in the brief | Assumption | Why |
|---|---|---|---|
| 1 | How does a buyer prove a purchase? | Every product box contains a unique QR code printed inside/under the packaging. Possessing the QR = having opened a purchased box. | The factory sells physical boxed products; a code that cannot be seen without opening the box is the simplest reliable proof without needing retailer integration or receipts. |
| 2 | Can a code be used more than once? | No. One QR code = one redemption by one customer, ever. | Prevents code sharing and resale of used boxes. |
| 3 | How many points does a product give? | A fixed number per product (`products.points_per_product`), set by the admin. | Simple, predictable, and lets the owner reward high-value products more. |
| 4 | What are rewards? | Physical items the factory hands out. Redeeming creates a *Pending* request with a unique code; the owner marks it *Fulfilled* once the customer has received it. | The factory ships/hands over goods itself, so fulfilment is a manual step. |
| 5 | Who can create accounts? | Customers register themselves (email + password). The admin account is created in the database, not through the website. | Prevents anyone from signing up as an administrator. |
| 6 | Can points expire? | No. | Not requested; adds complexity. |
| 7 | Are rewards limited? | Yes – each reward has a stock count; redemption is blocked at zero. Stock is managed by the admin. | Factory has a finite number of reward items. |
| 8 | One account per person? | One account per email address. Phone number is optional. | Email is the login; phone is only contact information. |
| 9 | Child profiles | Optional. Stores only a nickname and an age group, linked to the parent. Points belong to the parent account. | Toys are bought for children but adults own the account; minimal data about minors. |
| 10 | Manual points corrections | Admins can add/subtract points with a mandatory reason. These are stored as `adjustment` transactions (negative numbers = subtraction) and cannot make a balance negative. | Gives the owner a safe, auditable way to fix mistakes without editing the database. |

## Cancellations (explicitly postponed)

| # | Assumption | Why |
|---|---|---|
| 11 | Cancelling a redemption only changes its status to *Cancelled*. It does **not** refund points or put the reward back in stock. | The project owner decided refunds/stock restoration should be postponed until the database and business rules for it (e.g. what happens to already-fulfilled items, double refunds) are designed and approved. The admin screen states this clearly. |

## Technical

| # | Gap | Assumption | Why |
|---|---|---|---|
| 12 | Token format | 256-bit random token (`random_bytes(32)`, 64 hex characters) inside the QR URL: `…/scan.php?token=<token>`. | Cannot be guessed or enumerated. |
| 13 | Token storage | Only the SHA-256 hash is stored in the database. The raw token exists only inside the QR image. | A database leak does not reveal usable codes. |
| 14 | Where QR images live | `uploads/qr-codes/<id>.png`, blocked from direct web access; admins view/download them through `admin/qr-image.php`. | The images contain the secret tokens, so they must not be publicly downloadable. |
| 15 | Address inside QR codes | Comes from `APP_URL` in `.env`, otherwise from the page the admin is viewing. | Phones need a reachable address; hard-coding an IP breaks when the network changes. |
| 16 | Login required to scan | Yes. A logged-out scan redirects to login and returns to the scan afterwards. | Points must be credited to a known account. |
| 17 | Race conditions | Handled with database transactions and `SELECT … FOR UPDATE` row locks (InnoDB). | Two people scanning/redeeming at once must not both win. |
| 18 | Points never negative | Enforced in code before every deduction (and re-checked under lock). | Business rule. |
| 19 | Time zone | The application and database use the server's local time. | Single-location factory; avoids conversion complexity. |
| 20 | Hosting | Local XAMPP (Apache + MySQL/MariaDB, PHP 8.1+). No deployment yet. | Matches the development setup. |
| 21 | Passwords | Minimum 8 characters, bcrypt via `password_hash`. | Standard PHP practice. |
| 22 | Password reset | Not included. | Needs an email service; out of scope for this assignment. The "Forgot password" link was removed because it did nothing. |
| 23 | Email verification | Not included. | Same reason as above. |
| 24 | Rate limiting / lockout | Not implemented. Failed scans and logins are not throttled; failed scans are logged. | Token guessing is computationally impossible (2²⁵⁶), so the main risk is low; a production system would add throttling. |
| 25 | Product images | Stored as an uploaded file path or an external URL (one sample product uses an external URL). | Matches the existing data; external images may disappear. |
| 26 | Database changes | None. The application uses the existing schema unchanged; no migration is required. | Requirement: preserve existing data and schema. |
| 27 | Demo database | `database/schema.sql` contains the same structure with only demo products, rewards and two demo accounts. | The repository is public; real customer data (names, emails, hashes) must not be published. |

## Known data observation
One customer in the owner's database has a stored balance 30 points higher than their transaction history
explains. The application does not modify it; the admin *Reports → Balance check* panel flags it and the
admin can correct it with a manual adjustment. *(Cause unknown.)*
