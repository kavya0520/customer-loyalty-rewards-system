#!/usr/bin/env python3
"""
KiddoRewards - automated HTTP/database test suite (standard library only).

WHAT IT DOES
  Drives the running web application like a browser (register, log in, scan QR
  tokens, redeem rewards, use the admin pages) and checks the database after
  each step. It also fires parallel requests to prove the race-condition
  protection (two people using the same QR code / the last reward at once).

SAFETY
  * Run it against a COPY of the database (or a throw-away XAMPP instance), not
    your only copy of real data.
  * It only creates rows with a unique "TEST-<id>" marker (test customers,
    product, QR codes, rewards) and deletes exactly those rows at the end.
    Existing records are never edited. (Admin adjustments are made only on
    the test customers it created.)
  * QR-generation tests are SKIPPED (not run) if image files with the next QR ids
    already exist, because generating would overwrite them; only image files the
    run created itself are ever deleted.

HOW TO RUN (examples)
  Windows / XAMPP (PowerShell):
    $env:BASE_URL="http://localhost/customer-loyalty-system"
    $env:TEST_ADMIN_PASSWORD="<admin password>"
    $env:MYSQL_BIN="C:\\xampp\\mysql\\bin\\mysql.exe"
    python tests\\http_tests.py
  Linux / macOS:
    BASE_URL=http://127.0.0.1:8080 TEST_ADMIN_PASSWORD=... python3 tests/http_tests.py

SETTINGS (environment variables)
  BASE_URL (default http://localhost/customer-loyalty-system)
  TEST_ADMIN_EMAIL (default admin@kiddorewards.com), TEST_ADMIN_PASSWORD (required)
  MYSQL_BIN (default mysql), DB_NAME (default customer_loyalty_db),
  DB_USER (default root), DB_PASS (default empty), PROJECT_DIR (default: parent of /tests)
"""
import hashlib, http.cookiejar, os, re, secrets, subprocess, sys, threading, urllib.error, urllib.parse, urllib.request

BASE = os.environ.get("BASE_URL", "http://localhost/customer-loyalty-system").rstrip("/")
ADMIN_EMAIL = os.environ.get("TEST_ADMIN_EMAIL", "admin@kiddorewards.com")
ADMIN_PASS = os.environ.get("TEST_ADMIN_PASSWORD")
MYSQL = os.environ.get("MYSQL_BIN", "mysql")
DB = os.environ.get("DB_NAME", "customer_loyalty_db")
DBUSER = os.environ.get("DB_USER", "root")
DBPASS = os.environ.get("DB_PASS", "")
PROJECT = os.environ.get("PROJECT_DIR", os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
if not ADMIN_PASS:
    sys.exit("Set TEST_ADMIN_PASSWORD (see the header of this file).")

RUN = secrets.token_hex(3)
PW = "Test@" + secrets.token_hex(4)
results = []


# ----------------------------------------------------------------- helpers
def db(sql):
    cmd = [MYSQL, "-u" + DBUSER, "-N", "-B", DB, "-e", sql]
    if DBPASS:
        cmd.insert(2, "-p" + DBPASS)
    out = subprocess.run(cmd, capture_output=True, text=True)
    if out.returncode != 0:
        raise RuntimeError(out.stderr)
    return [line.split("\t") for line in out.stdout.strip().splitlines() if line != ""]

def one(sql):
    rows = db(sql)
    return rows[0][0] if rows else None

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k):
        return None

class Client:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
    def _do(self, req):
        try:
            r = self.op.open(req, timeout=30)
            return r.status, r.read().decode("utf-8", "replace"), r.headers.get("Location", "")
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace"), e.headers.get("Location", "")
    def get(self, path):
        return self._do(urllib.request.Request(BASE + path))
    def raw_get(self, path):
        try:
            r = self.op.open(BASE + path, timeout=30)
            return r.status, r.read(), r.headers.get("Content-Type", "")
        except urllib.error.HTTPError as e:
            return e.code, b"", ""
    def csrf(self, page):
        _, html, _ = self.get(page)
        m = re.search(r'name="csrf_token"\s+value="([a-f0-9]+)"', html)
        return m.group(1) if m else ""
    def post(self, path, data, token_page=None, with_csrf=True):
        d = dict(data)
        if with_csrf:
            d["csrf_token"] = self.csrf(token_page or path)
        body = urllib.parse.urlencode(d, doseq=True).encode()
        return self._do(urllib.request.Request(BASE + path, data=body))
    def session_id(self):
        for c in self.jar:
            if c.name == "PHPSESSID":
                return c.value
    def login(self, email, password):
        return self.post("/login.php", {"email": email, "password": password})
    def logged_in(self):
        return self.get("/customer/dashboard.php")[0] == 200 or self.get("/admin/dashboard.php")[0] == 200

def check(name, cond, detail=""):
    results.append((name, bool(cond), detail))
    print(("PASS  " if cond else "FAIL  ") + name + (f"   [{detail}]" if detail and not cond else ""))

def section(title):
    print("\n== " + title)

def balance(uid):
    return int(one(f"SELECT points_balance FROM users WHERE id={uid}"))

def count(sql):
    return int(one(sql))

def token_pair():
    t = secrets.token_hex(32)
    return t, hashlib.sha256(t.encode()).hexdigest()

def parallel(fns):
    barrier = threading.Barrier(len(fns))
    out = [None] * len(fns)
    def run(i):
        barrier.wait()
        out[i] = fns[i]()
    ts = [threading.Thread(target=run, args=(i,)) for i in range(len(fns))]
    [t.start() for t in ts]; [t.join() for t in ts]
    return out


created = {"users": [], "products": [], "rewards": [], "qr": [], "files": []}

def make_customer(tag, name=None):
    email = f"test-{RUN}-{tag}@example.test"
    c = Client()
    c.post("/register.php", {"name": name or f"TEST-{RUN}-{tag}", "email": email, "phone": "9000000000",
                             "password": PW, "confirm_password": PW})
    uid = one(f"SELECT id FROM users WHERE email='{email}'")
    if uid:
        created["users"].append(int(uid))
        c.login(email, PW)
    return c, (int(uid) if uid else None), email

def insert_id(sql):
    """Run an INSERT and return its auto-increment id (same DB connection)."""
    return int(db(sql + "; SELECT LAST_INSERT_ID()")[-1][0])

def make_product(name, points, active=1):
    pid = insert_id(f"INSERT INTO products (name, category, age_group, points_per_product, is_active) "
                    f"VALUES ('TEST-{RUN}-{name}', 'Educational Toys', '3-8 years', {points}, {active})")
    created["products"].append(pid)
    return pid

def make_qr(pid, batch="TEST"):
    t, h = token_pair()
    qid = insert_id(f"INSERT INTO qr_codes (token_hash, product_id, batch_number) VALUES ('{h}', {pid}, 'TEST-{RUN}')")
    created["qr"].append(qid)
    return t, qid

def make_reward(name, pts, stock, active=1):
    rid = insert_id(f"INSERT INTO rewards (name, description, points_required, stock, is_active) "
                    f"VALUES ('TEST-{RUN}-{name}', 'test', {pts}, {stock}, {active})")
    created["rewards"].append(rid)
    return rid

def scan(client, token):
    return client.post("/scan.php", {"token": token}, token_page="/customer/profile.php")

def redeem(client, reward_id):
    return client.post("/customer/rewards.php", {"reward_id": reward_id}, token_page="/customer/rewards.php")


# ------------------------------------------------------------------- tests
def main():
    admin = Client()
    admin.login(ADMIN_EMAIL, ADMIN_PASS)
    if admin.get("/admin/dashboard.php")[0] != 200:
        sys.exit("Could not log in as admin - check TEST_ADMIN_EMAIL / TEST_ADMIN_PASSWORD / BASE_URL.")

    snap_users = count("SELECT COUNT(*) FROM users")
    existing_snapshot = db("SELECT id, points_balance FROM users ORDER BY id")
    existing_rewards = db("SELECT id, stock, points_required, is_active FROM rewards ORDER BY id")
    existing_qr = db("SELECT id, status, redeemed_by FROM qr_codes ORDER BY id")

    # ---------- registration & login
    section("Registration and login")
    c = Client()
    before = count("SELECT COUNT(*) FROM users")
    c.post("/register.php", {"name": "x", "email": "not-an-email", "phone": "", "password": PW, "confirm_password": PW})
    c.post("/register.php", {"name": "x", "email": f"t-{RUN}-a@example.test", "phone": "", "password": "short", "confirm_password": "short"})
    c.post("/register.php", {"name": "x", "email": f"t-{RUN}-b@example.test", "phone": "", "password": PW, "confirm_password": PW + "x"})
    c.post("/register.php", {"name": "x", "email": f"t-{RUN}-c@example.test", "phone": "abc", "password": PW, "confirm_password": PW})
    check("Invalid registrations (bad email, short/mismatched password, bad phone) create no user", count("SELECT COUNT(*) FROM users") == before)

    A, a_id, a_email = make_customer("A")
    check("Valid registration creates a customer account", a_id is not None)
    check("Password is stored as a bcrypt hash, not plain text",
          one(f"SELECT LEFT(password,4) FROM users WHERE id={a_id}") == "$2y$" and PW not in one(f"SELECT password FROM users WHERE id={a_id}"))
    s, _, _ = Client().post("/register.php", {"name": "dup", "email": a_email, "phone": "", "password": PW, "confirm_password": PW})
    check("Duplicate email is rejected", count(f"SELECT COUNT(*) FROM users WHERE email='{a_email}'") == 1)
    check("Customer can log in and reach the dashboard", A.get("/customer/dashboard.php")[0] == 200)

    bad = Client()
    st, body, loc = bad.login(a_email, "wrong-password")
    check("Wrong password does not log in", not bad.logged_in())
    bad2 = Client()
    bad2.login("nobody@example.test", PW)
    check("Unknown email does not log in", not bad2.logged_in())
    inj = Client()
    st, body, loc = inj.login("' OR '1'='1' -- ", "x")
    check("SQL injection in the login form fails safely (no login, no server error)", not inj.logged_in() and st < 500)
    st, _, _ = Client().post("/login.php", {"email": a_email, "password": PW}, with_csrf=False)
    check("Login without CSRF token is rejected (403)", st == 403)
    fx = Client()
    fx.get("/login.php"); sid_before = fx.session_id()
    fx.login(a_email, PW); sid_after = fx.session_id()
    check("Session ID changes after login (session fixation protection)", sid_before and sid_after and sid_before != sid_after)

    d_client, d_id, d_email = make_customer("D")
    db(f"UPDATE users SET is_active=0 WHERE id={d_id}")
    dd = Client(); dd.login(d_email, PW)
    check("Deactivated account cannot log in", not dd.logged_in())
    st, _, _ = d_client.get("/customer/dashboard.php")
    check("Deactivated account's existing session is sent away from the dashboard", st != 200, f"status {st}")

    # ---------- authorization
    section("Admin / customer authorization")
    anon = Client()
    admin_pages = ["dashboard", "products", "qr-management", "customers", "rewards", "redemptions", "transactions", "scan-logs", "reports"]
    cust_pages = ["dashboard", "rewards", "points-history", "redemption-history", "profile", "children"]
    check("Anonymous visitors are redirected to login from every admin page",
          all(anon.get(f"/admin/{p}.php")[0] == 302 for p in admin_pages))
    check("Anonymous visitors are redirected to login from every customer page",
          all(anon.get(f"/customer/{p}.php")[0] == 302 for p in cust_pages))
    check("Customers get 403 on every admin page", all(A.get(f"/admin/{p}.php")[0] == 403 for p in admin_pages))
    check("Admin gets 403 on customer-only pages", all(admin.get(f"/customer/{p}.php")[0] == 403 for p in cust_pages))
    st, _, _ = A.post("/admin/customers.php", {"action": "adjust_points", "user_id": a_id, "direction": "add", "amount": 999, "reason": "hack"}, token_page="/customer/profile.php")
    check("Customer cannot call admin actions (points adjustment) - 403 and balance unchanged", st == 403 and balance(a_id) == 0)
    st, _, _ = A.get("/admin/qr-image.php?id=1")
    check("Customer cannot view QR images through the admin endpoint", st == 403)
    st, _, _ = anon.get("/test-connection.php")
    check("Diagnostic page test-connection.php is blocked for non-admins", st == 403)
    check("Diagnostic page is available to admin", admin.get("/test-connection.php")[0] == 200)

    # ---------- QR generation
    section("QR generation")
    pid = make_product("Toy", 40)
    inactive_pid = make_product("Inactive", 10, active=0)
    # SAFETY: the QR generator writes uploads/qr-codes/<id>.png. If files with the next ids already exist
    # (database and image folder out of step) generating would overwrite real QR images, so skip instead.
    next_id = int(one("SELECT AUTO_INCREMENT FROM information_schema.TABLES "
                      f"WHERE TABLE_SCHEMA='{DB}' AND TABLE_NAME='qr_codes'"))
    clash = [i for i in range(next_id, next_id + 3)
             if os.path.exists(os.path.join(PROJECT, "uploads", "qr-codes", f"{i}.png"))]
    if clash:
        print(f"SKIP  QR generation tests: image files {clash} already exist and would be overwritten")
    else:
        existing_qr_ids = {r[0] for r in db("SELECT id FROM qr_codes")}
        st, _, _ = admin.post("/admin/qr-management.php", {"product_id": pid, "quantity": 3, "batch_number": f"TEST-{RUN}"}, token_page="/admin/qr-management.php")
        new_rows = [r for r in db(f"SELECT id, token_hash, status FROM qr_codes WHERE product_id={pid} AND batch_number='TEST-{RUN}'")]
        for r in new_rows:
            created["qr"].append(int(r[0]))
            created["files"].append(int(r[0]))
        check("Admin generates the requested number of QR codes", len(new_rows) == 3, f"found {len(new_rows)}")
        check("Every generated QR code has a unique 64-character token hash", len(new_rows) > 0 and len({r[1] for r in new_rows}) == len(new_rows) and all(len(r[1]) == 64 for r in new_rows))
        check("New QR codes start as 'unused'", len(new_rows) > 0 and all(r[2] == "unused" for r in new_rows))
        check("QR images were written to disk", len(new_rows) > 0 and all(os.path.isfile(os.path.join(PROJECT, "uploads", "qr-codes", f"{r[0]}.png")) for r in new_rows))
        if new_rows:
            stt, data, ctype = admin.raw_get(f"/admin/qr-image.php?id={new_rows[0][0]}")
            check("Admin can view a QR image through the protected endpoint", stt == 200 and data[:4] == b"\x89PNG")
        n_before = count(f"SELECT COUNT(*) FROM qr_codes WHERE product_id={pid}")
        admin.post("/admin/qr-management.php", {"product_id": pid, "quantity": 0, "batch_number": f"TEST-{RUN}"}, token_page="/admin/qr-management.php")
        admin.post("/admin/qr-management.php", {"product_id": pid, "quantity": 101, "batch_number": f"TEST-{RUN}"}, token_page="/admin/qr-management.php")
        admin.post("/admin/qr-management.php", {"product_id": pid, "quantity": "abc", "batch_number": f"TEST-{RUN}"}, token_page="/admin/qr-management.php")
        check("QR generation rejects quantity 0, 101 and non-numeric input", count(f"SELECT COUNT(*) FROM qr_codes WHERE product_id={pid}") == n_before)
        check("token_hash column has a UNIQUE index in the database", any("UNIQUE" in r[0].upper() and "token_hash" in r[0] for r in [[x] for x in db("SHOW CREATE TABLE qr_codes")[0][1].replace("\\n", "\n").split("\n")]))

    # ---------- scanning
    section("QR scanning and points")
    t1, q1 = make_qr(pid)
    st, _, loc = anon.get(f"/scan.php?token={t1}")
    check("Scanning while logged out redirects to login", st == 302 and "login.php" in loc, loc)
    bal0 = balance(a_id)
    scan(A, t1)
    check("Valid scan awards the product's points", balance(a_id) == bal0 + 40, f"{bal0} -> {balance(a_id)}")
    check("QR becomes 'redeemed' and records who/when",
          db(f"SELECT status, redeemed_by, redeemed_at IS NOT NULL FROM qr_codes WHERE id={q1}")[0] == ["redeemed", str(a_id), "1"])
    check("One 'earned' transaction is linked to the QR code", count(f"SELECT COUNT(*) FROM point_transactions WHERE user_id={a_id} AND type='earned' AND qr_code_id={q1} AND points=40") == 1)
    check("A successful scan is logged", count(f"SELECT COUNT(*) FROM scan_logs WHERE user_id={a_id} AND qr_code_id={q1} AND status='success'") == 1)

    scan(A, t1)
    check("Repeat scan by the same customer is refused (no extra points)", balance(a_id) == bal0 + 40)
    check("Repeat scan is logged as failed", count(f"SELECT COUNT(*) FROM scan_logs WHERE qr_code_id={q1} AND status='failed'") >= 1)
    B, b_id, _ = make_customer("B")
    scan(B, t1)
    check("A different customer cannot reuse an already redeemed QR", balance(b_id) == 0 and one(f"SELECT redeemed_by FROM qr_codes WHERE id={q1}") == str(a_id))

    fails_before = count("SELECT COUNT(*) FROM scan_logs WHERE status='failed'")
    states_before = (balance(a_id), count("SELECT COUNT(*) FROM point_transactions"))
    st1 = scan(A, "abc")[0]; st2 = scan(A, "A" * 64)[0]; st3 = scan(A, "a" * 63)[0]
    st4 = scan(A, "' OR 1=1 -- ")[0]; st5 = scan(A, "a" * 64 + "' OR '1'='1")[0]
    st6 = A.post("/scan.php", {"token": ["x", "y"]}, token_page="/customer/profile.php")[0]
    st7 = scan(A, secrets.token_hex(32))[0]
    check("Malformed tokens (short, uppercase, SQL text, arrays) never cause a server error", max(st1, st2, st3, st4, st5, st6, st7) < 500)
    check("Malformed and unknown tokens award nothing", states_before == (balance(a_id), count("SELECT COUNT(*) FROM point_transactions")))
    check("Invalid scans are logged as failed", count("SELECT COUNT(*) FROM scan_logs WHERE status='failed'") > fails_before)
    st, _, _ = A.post("/scan.php", {"token": make_qr(pid)[0]}, with_csrf=False)
    check("Scan without CSRF token is rejected (403)", st == 403)
    ti, qi = make_qr(inactive_pid)
    bal = balance(a_id)
    scan(A, ti)
    check("QR for an inactive product awards nothing and stays unused", balance(a_id) == bal and one(f"SELECT status FROM qr_codes WHERE id={qi}") == "unused")

    wins = 0
    for rnd in range(5):
        tr, qr_ = make_qr(pid)
        # fresh customers every round so balances start at zero
        C1, c1, _ = make_customer(f"R1-{rnd}"); C2, c2, _ = make_customer(f"R2-{rnd}")
        parallel([lambda: scan(C1, tr), lambda: scan(C2, tr)])
        winners = count(f"SELECT COUNT(*) FROM point_transactions WHERE qr_code_id={qr_} AND type='earned'")
        if winners == 1 and balance(c1) + balance(c2) == 40:
            wins += 1
    check("Race test: two customers scanning the same QR at the same instant - exactly one gets the points (5 rounds)", wins == 5, f"{wins}/5 correct")
    check("Double-submit race: same customer, same QR, two simultaneous requests - points awarded once",
          (lambda: (lambda t, q, cl: (parallel([lambda: scan(cl, t), lambda: scan(cl, t)]), count(f"SELECT COUNT(*) FROM point_transactions WHERE qr_code_id={q} AND type='earned'") == 1)[1])(*make_qr(pid), make_customer('R3')[0]))())

    # ---------- points & history
    section("Points calculation and history")
    for _ in range(5):
        scan(A, make_qr(pid)[0])
    ledger = int(one(f"SELECT COALESCE(SUM(CASE WHEN type='earned' THEN points WHEN type='redeemed' THEN -points ELSE points END),0) FROM point_transactions WHERE user_id={a_id}"))
    check("Balance equals earned - redeemed (+/- adjustments) from the transaction history", balance(a_id) == ledger, f"{balance(a_id)} vs {ledger}")
    st, html, _ = A.get("/customer/points-history.php")
    check("Points history page shows the customer's earned entries", st == 200 and "+40" in html)
    check("Points history filter works (earned only)", A.get("/customer/points-history.php?filter=earned")[0] == 200 and "Redeemed</span>" not in A.get("/customer/points-history.php?filter=earned")[1])
    st, html, _ = B.get("/customer/points-history.php")
    check("A customer only sees their own history", "+40" not in html)

    # ---------- redemption
    section("Reward redemption")
    r_cheap = make_reward("Cheap", 40, 5)
    r_exp = make_reward("Expensive", 100000, 5)
    r_oos = make_reward("OutOfStock", 10, 0)
    r_off = make_reward("Inactive", 10, 5, active=0)
    snap = lambda: (balance(a_id), count("SELECT COUNT(*) FROM redemptions"), count(f"SELECT stock FROM rewards WHERE id={r_cheap}"))
    s0 = snap()
    redeem(A, r_exp)
    check("Insufficient points: redemption refused, nothing changes", snap() == s0 and one(f"SELECT stock FROM rewards WHERE id={r_exp}") == "5")
    redeem(A, r_oos)
    check("Out-of-stock reward cannot be redeemed", snap() == s0 and one(f"SELECT stock FROM rewards WHERE id={r_oos}") == "0")
    redeem(A, r_off)
    check("Inactive reward cannot be redeemed", snap() == s0)
    st = [redeem(A, 99999999)[0], redeem(A, -5)[0], redeem(A, "abc")[0], redeem(A, "1 OR 1=1")[0]]
    check("Non-existent, negative and non-numeric reward IDs are rejected safely", snap() == s0 and max(st) < 500)
    st, _, _ = A.post("/customer/rewards.php", {"reward_id": r_cheap}, with_csrf=False)
    check("Redeem without CSRF token is rejected (403)", st == 403 and snap() == s0)

    bal_a = balance(a_id)
    redeem(A, r_cheap)
    row = db(f"SELECT id, points_used, redemption_code, status FROM redemptions WHERE user_id={a_id} AND reward_id={r_cheap}")
    check("Successful redemption creates a pending redemption with the right points", len(row) == 1 and row[0][1] == "40" and row[0][3] == "pending")
    check("Redemption code has the KIDDO- format", bool(row) and re.fullmatch(r"KIDDO-[A-F0-9]{12}", row[0][2]) is not None)
    check("Points are deducted correctly", balance(a_id) == bal_a - 40)
    check("Reward stock decreases by exactly one", one(f"SELECT stock FROM rewards WHERE id={r_cheap}") == "4")
    check("A 'redeemed' transaction is recorded", count(f"SELECT COUNT(*) FROM point_transactions WHERE user_id={a_id} AND type='redeemed' AND points=40") == 1)
    st, html, _ = A.get("/customer/redemption-history.php")
    check("Redemption history shows the code and pending status", row and row[0][2] in html and "pending" in html.lower())
    st, html, _ = B.get("/customer/redemption-history.php")
    check("Another customer cannot see this redemption", row and row[0][2] not in html)

    # race: one customer, exactly enough points for ONE redemption, two requests at once
    E, e_id, _ = make_customer("E")
    admin.post("/admin/customers.php", {"action": "adjust_points", "user_id": e_id, "direction": "add", "amount": 40, "reason": "test setup"}, token_page="/admin/customers.php")
    parallel([lambda: redeem(E, r_cheap), lambda: redeem(E, r_cheap)])
    check("Race test: 2 simultaneous redemptions with points for only one - one succeeds, balance never negative",
          count(f"SELECT COUNT(*) FROM redemptions WHERE user_id={e_id}") == 1 and balance(e_id) == 0)
    # race: last item in stock, two different customers
    r_one = make_reward("LastOne", 40, 1)
    F, f_id, _ = make_customer("F"); G, g_id, _ = make_customer("G")
    for uid in (f_id, g_id):
        admin.post("/admin/customers.php", {"action": "adjust_points", "user_id": uid, "direction": "add", "amount": 40, "reason": "test setup"}, token_page="/admin/customers.php")
    parallel([lambda: redeem(F, r_one), lambda: redeem(G, r_one)])
    check("Race test: last item in stock redeemed by two customers at once - exactly one wins, stock never negative",
          count(f"SELECT COUNT(*) FROM redemptions WHERE reward_id={r_one}") == 1 and one(f"SELECT stock FROM rewards WHERE id={r_one}") == "0" and balance(f_id) + balance(g_id) == 40)
    codes = db(f"SELECT redemption_code FROM redemptions WHERE reward_id IN ({r_cheap},{r_one})")
    check("Redemption codes are unique", len({c[0] for c in codes}) == len(codes) and len(codes) >= 3)

    # ---------- admin
    section("Admin redemption handling, customers and rewards")
    rid = int(row[0][0])
    anon_status = Client().post("/admin/redemptions.php", {"redemption_id": rid, "status": "fulfilled"}, with_csrf=False)[0]
    check("Anonymous/CSRF-less status change is blocked", anon_status in (302, 403) and one(f"SELECT status FROM redemptions WHERE id={rid}") == "pending")
    st, _, _ = A.post("/admin/redemptions.php", {"redemption_id": rid, "status": "fulfilled"}, token_page="/customer/profile.php")
    check("A customer cannot fulfil a redemption (403)", st == 403 and one(f"SELECT status FROM redemptions WHERE id={rid}") == "pending")
    admin.post("/admin/redemptions.php", {"redemption_id": rid, "status": "hacked"}, token_page="/admin/customers.php")
    check("Invalid status value is rejected", one(f"SELECT status FROM redemptions WHERE id={rid}") == "pending")
    admin.post("/admin/redemptions.php", {"redemption_id": rid, "status": "fulfilled"}, token_page="/admin/customers.php")
    check("Admin can mark a redemption as fulfilled", one(f"SELECT status FROM redemptions WHERE id={rid}") == "fulfilled")
    admin.post("/admin/redemptions.php", {"redemption_id": rid, "status": "cancelled"}, token_page="/admin/customers.php")
    check("A processed redemption cannot be changed again", one(f"SELECT status FROM redemptions WHERE id={rid}") == "fulfilled")
    erow = db(f"SELECT id FROM redemptions WHERE user_id={e_id}")[0][0]
    bal_e, stock_c = balance(e_id), one(f"SELECT stock FROM rewards WHERE id={r_cheap}")
    admin.post("/admin/redemptions.php", {"redemption_id": erow, "status": "cancelled"}, token_page="/admin/customers.php")
    check("Admin can cancel a pending redemption", one(f"SELECT status FROM redemptions WHERE id={erow}") == "cancelled")
    check("Cancellation does NOT refund points or restore stock (intentionally postponed feature)",
          balance(e_id) == bal_e and one(f"SELECT stock FROM rewards WHERE id={r_cheap}") == stock_c)

    bal = balance(a_id)
    admin.post("/admin/customers.php", {"action": "adjust_points", "user_id": a_id, "direction": "subtract", "amount": bal + 1, "reason": "too much"}, token_page="/admin/customers.php")
    check("Admin adjustment that would make the balance negative is refused", balance(a_id) == bal)
    admin.post("/admin/customers.php", {"action": "adjust_points", "user_id": a_id, "direction": "add", "amount": 10, "reason": "goodwill"}, token_page="/admin/customers.php")
    check("Admin adjustment adds points and records an 'adjustment' transaction", balance(a_id) == bal + 10 and count(f"SELECT COUNT(*) FROM point_transactions WHERE user_id={a_id} AND type='adjustment'") == 1)
    admin.post("/admin/rewards.php", {"action": "save", "name": f"TEST-{RUN}-neg", "points_required": -5, "stock": 3, "description": ""}, token_page="/admin/rewards.php")
    admin.post("/admin/rewards.php", {"action": "save", "name": f"TEST-{RUN}-negstock", "points_required": 5, "stock": -3, "description": ""}, token_page="/admin/rewards.php")
    check("Admin reward form rejects negative points and negative stock", count(f"SELECT COUNT(*) FROM rewards WHERE name LIKE 'TEST-{RUN}-neg%'") == 0)
    admin.post("/admin/rewards.php", {"action": "stock", "reward_id": r_cheap, "change": -1000}, token_page="/admin/rewards.php")
    check("Stock cannot be reduced below zero", int(one(f"SELECT stock FROM rewards WHERE id={r_cheap}")) >= 0)
    admin.post("/admin/rewards.php", {"action": "toggle", "reward_id": r_cheap}, token_page="/admin/rewards.php")
    check("Admin can deactivate a reward", one(f"SELECT is_active FROM rewards WHERE id={r_cheap}") == "0")
    st, html, _ = admin.get("/admin/customers.php?q=" + urllib.parse.quote("' OR 1=1 -- "))
    check("SQL injection in the customer search is harmless", st == 200 and "SQL" not in html)
    for u in ("/admin/transactions.php?type=" + urllib.parse.quote("x' OR '1'='1"), "/admin/scan-logs.php?q=%25%27", "/admin/customers.php?id=0%20OR%201=1", "/admin/transactions.php?from=not-a-date"):
        check(f"Hostile query string handled safely: {u[:60]}", admin.get(u)[0] < 500)
    check("Transactions, scan logs and reports pages load", all(admin.get(f"/admin/{p}.php")[0] == 200 for p in ("transactions", "scan-logs", "reports")))

    # ---------- XSS
    section("Output escaping (XSS)")
    X, x_id, _ = make_customer("X", name="<script>alert(1)</script>")
    scan(X, make_qr(pid)[0])
    pages = ["/admin/customers.php", f"/admin/customers.php?id={x_id}", "/admin/transactions.php", "/admin/scan-logs.php", "/admin/redemptions.php", "/admin/reports.php"]
    check("A script tag in a customer's name is escaped on every admin page", all("<script>alert(1)</script>" not in admin.get(p)[1] for p in pages))
    check("...and on the customer's own pages", all("<script>alert(1)</script>" not in X.get(p)[1] for p in ("/customer/dashboard.php", "/customer/profile.php")))
    r_x = make_reward("<img src=x onerror=alert(1)>", 10, 3)
    st, html, _ = A.get("/customer/rewards.php")
    check("HTML inside a reward name is escaped for customers", "<img src=x onerror=alert(1)>" not in html)

    # ---------- integrity
    section("Data integrity")
    check("No test customer has a negative balance", count(f"SELECT COUNT(*) FROM users WHERE id IN ({','.join(map(str, created['users']))}) AND points_balance < 0") == 0)
    check("No reward has negative stock", count("SELECT COUNT(*) FROM rewards WHERE stock < 0") == 0)
    check("Every redeemed QR has exactly one earning transaction", count(f"SELECT COUNT(*) FROM qr_codes q WHERE q.id IN ({','.join(map(str, created['qr']))}) AND q.status='redeemed' AND (SELECT COUNT(*) FROM point_transactions t WHERE t.qr_code_id=q.id AND t.type='earned') <> 1") == 0)
    check("Pre-existing users' balances were not changed by the tests",
          existing_snapshot == [r for r in db("SELECT id, points_balance FROM users ORDER BY id") if int(r[0]) in {int(x[0]) for x in existing_snapshot}])
    check("Pre-existing rewards and QR codes were not changed by the tests",
          existing_rewards == [r for r in db("SELECT id, stock, points_required, is_active FROM rewards ORDER BY id") if r[0] in {x[0] for x in existing_rewards}]
          and existing_qr == [r for r in db("SELECT id, status, redeemed_by FROM qr_codes ORDER BY id") if r[0] in {x[0] for x in existing_qr}])


def cleanup():
    print("\n== Cleaning up test data")
    u = ",".join(map(str, created["users"])) or "0"
    p = ",".join(map(str, created["products"])) or "0"
    r = ",".join(map(str, created["rewards"])) or "0"
    q = ",".join(map(str, created["qr"])) or "0"
    try:
        db(f"DELETE FROM scan_logs WHERE user_id IN ({u}) OR qr_code_id IN ({q})")
        db(f"DELETE FROM point_transactions WHERE user_id IN ({u}) OR qr_code_id IN ({q})")
        db(f"DELETE FROM redemptions WHERE user_id IN ({u}) OR reward_id IN ({r})")
        db(f"DELETE FROM child_profiles WHERE parent_id IN ({u})")
        db(f"DELETE FROM qr_codes WHERE id IN ({q}) OR product_id IN ({p})")
        db(f"DELETE FROM users WHERE id IN ({u})")
        db(f"DELETE FROM rewards WHERE id IN ({r}) OR name LIKE 'TEST-{RUN}-%'")
        db(f"DELETE FROM products WHERE id IN ({p})")
        for qid in created["files"]:   # only images this run generated itself
            f = os.path.join(PROJECT, "uploads", "qr-codes", f"{qid}.png")
            if os.path.isfile(f):
                os.remove(f)
        print("Test rows removed.")
    except Exception as e:
        print("Cleanup problem (remove rows containing 'TEST-%s' manually):" % RUN, e)


if __name__ == "__main__":
    try:
        main()
    finally:
        cleanup()
    failed = [r for r in results if not r[1]]
    print(f"\nRESULT: {len(results) - len(failed)} passed, {len(failed)} failed, {len(results)} total")
    for name, _, detail in failed:
        print("  FAILED:", name, detail)
    sys.exit(1 if failed else 0)
