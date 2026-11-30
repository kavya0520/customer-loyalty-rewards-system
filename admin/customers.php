<?php

require_once '../config/bootstrap.php';
requireAdmin();

/* ------------------------------------------------------------------
 * POST actions: toggle account status / manual points adjustment
 * ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $action = $_POST['action'] ?? '';
    $customerId = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

    if (!$customerId || $customerId < 1) {
        setFlash('danger', 'Invalid customer.');
        header('Location: customers.php');
        exit;
    }

    $back = 'customers.php?id=' . $customerId;

    try {

        if ($action === 'toggle_status') {

            $stmt = $pdo->prepare(
                "UPDATE users SET is_active = 1 - is_active
                 WHERE id = ? AND role = 'customer'"
            );
            $stmt->execute([$customerId]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Customer not found.');
            }
            setFlash('success', 'Account status updated.');

        } elseif ($action === 'adjust_points') {

            $direction = $_POST['direction'] ?? '';
            $amount = filter_input(INPUT_POST, 'amount', FILTER_VALIDATE_INT);
            $reason = trim((string)($_POST['reason'] ?? ''));

            if (!in_array($direction, ['add', 'subtract'], true)) {
                throw new RuntimeException('Choose add or subtract.');
            }
            if (!$amount || $amount < 1 || $amount > 100000) {
                throw new RuntimeException('Enter a whole number of points between 1 and 100000.');
            }
            if ($reason === '' || mb_strlen($reason) > 150) {
                throw new RuntimeException('A reason (max 150 characters) is required.');
            }

            $signed = $direction === 'add' ? $amount : -$amount;

            $pdo->beginTransaction();

            // Lock the customer row so the balance check is reliable.
            $stmt = $pdo->prepare(
                "SELECT points_balance FROM users
                 WHERE id = ? AND role = 'customer' FOR UPDATE"
            );
            $stmt->execute([$customerId]);
            $balance = $stmt->fetchColumn();

            if ($balance === false) {
                throw new RuntimeException('Customer not found.');
            }
            if ((int)$balance + $signed < 0) {
                throw new RuntimeException('This adjustment would make the balance negative.');
            }

            $pdo->prepare(
                "UPDATE users SET points_balance = points_balance + ? WHERE id = ?"
            )->execute([$signed, $customerId]);

            $pdo->prepare(
                "INSERT INTO point_transactions (user_id, type, points, description)
                 VALUES (?, 'adjustment', ?, ?)"
            )->execute([
                $customerId,
                $signed,
                'Admin adjustment: ' . $reason,
            ]);

            $pdo->commit();
            setFlash('success', 'Points adjusted successfully.');

        } else {
            throw new RuntimeException('Unknown action.');
        }

    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Customer action error: ' . $e->getMessage());
        setFlash('danger', 'Something went wrong. Please try again.');
    }

    header('Location: ' . $back);
    exit;
}

/* ------------------------------------------------------------------
 * DETAIL VIEW  (?id=)
 * ------------------------------------------------------------------ */
$detailId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$customer = null;

if ($detailId) {
    $stmt = $pdo->prepare(
        "SELECT id, name, email, phone, points_balance, is_active, created_at
         FROM users WHERE id = ? AND role = 'customer'"
    );
    $stmt->execute([$detailId]);
    $customer = $stmt->fetch();

    if (!$customer) {
        setFlash('danger', 'Customer not found.');
        header('Location: customers.php');
        exit;
    }

    $stmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN type = 'earned'     THEN points END), 0) AS earned,
            COALESCE(SUM(CASE WHEN type = 'redeemed'   THEN points END), 0) AS redeemed,
            COALESCE(SUM(CASE WHEN type = 'adjustment' THEN points END), 0) AS adjusted
         FROM point_transactions WHERE user_id = ?"
    );
    $stmt->execute([$detailId]);
    $totals = $stmt->fetch();

    $stmt = $pdo->prepare(
        "SELECT type, points, description, created_at
         FROM point_transactions WHERE user_id = ?
         ORDER BY id DESC LIMIT 10"
    );
    $stmt->execute([$detailId]);
    $recentTransactions = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT r.redemption_code, r.points_used, r.status, r.redeemed_at, rw.name AS reward_name
         FROM redemptions r INNER JOIN rewards rw ON rw.id = r.reward_id
         WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 10"
    );
    $stmt->execute([$detailId]);
    $recentRedemptions = $stmt->fetchAll();

    $stmt = $pdo->prepare(
        "SELECT status, message, scanned_at FROM scan_logs
         WHERE user_id = ? ORDER BY id DESC LIMIT 10"
    );
    $stmt->execute([$detailId]);
    $recentScans = $stmt->fetchAll();

    $ledger = (int)$totals['earned'] - (int)$totals['redeemed'] + (int)$totals['adjusted'];
    $ledgerMismatch = $ledger !== (int)$customer['points_balance'];

    $pageTitle = 'Customer Details';
    $pageSubtitle = $customer['name'];

} else {

    /* --------------------------------------------------------------
     * LIST VIEW with search, status filter and pagination
     * -------------------------------------------------------------- */
    $search = getString('q');
    $status = getString('status', 10);
    $perPage = 10;
    $page = currentPage();

    $where = ["u.role = 'customer'"];
    $params = [];

    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $where[] = '(u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
        array_push($params, $like, $like, $like);
    }
    if ($status === 'active') {
        $where[] = 'u.is_active = 1';
    } elseif ($status === 'inactive') {
        $where[] = 'u.is_active = 0';
    } else {
        $status = '';
    }

    $whereSql = implode(' AND ', $where);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users u WHERE $whereSql");
    $stmt->execute($params);
    $totalRows = (int)$stmt->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $stmt = $pdo->prepare(
        "SELECT u.id, u.name, u.email, u.phone, u.points_balance, u.is_active, u.created_at,
                (SELECT COUNT(*) FROM scan_logs s WHERE s.user_id = u.id AND s.status = 'success') AS scans,
                (SELECT COUNT(*) FROM redemptions r WHERE r.user_id = u.id) AS redemptions
         FROM users u
         WHERE $whereSql
         ORDER BY u.id DESC
         LIMIT $perPage OFFSET $offset"
    );
    $stmt->execute($params);
    $customers = $stmt->fetchAll();

    $pageTitle = 'Customers';
    $pageSubtitle = 'Search and manage customer accounts.';
}

require '../includes/admin-header.php';
echo renderFlash();
?>

<?php if ($customer): ?>

    <p><a href="customers.php" class="btn btn-outline-secondary btn-sm">← Back to customers</a></p>

    <div class="summary-grid">
        <div class="summary-chip">
            <p>Points balance</p>
            <h3><?= number_format((int)$customer['points_balance']) ?></h3>
        </div>
        <div class="summary-chip">
            <p>Total earned</p>
            <h3 class="points-plus"><?= number_format((int)$totals['earned']) ?></h3>
        </div>
        <div class="summary-chip">
            <p>Total redeemed</p>
            <h3 class="points-minus"><?= number_format((int)$totals['redeemed']) ?></h3>
        </div>
        <div class="summary-chip">
            <p>Account status</p>
            <h3><?= statusBadge($customer['is_active'] ? 'active' : 'inactive') ?></h3>
        </div>
    </div>

    <?php if ($ledgerMismatch): ?>
        <div class="alert alert-warning">
            The stored balance (<?= number_format((int)$customer['points_balance']) ?>) does not match the
            transaction history (<?= number_format($ledger) ?> points). The difference is
            <?= number_format((int)$customer['points_balance'] - $ledger) ?>.
            Use a manual adjustment below if the history should be corrected.
        </div>
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="panel h-100">
                <div class="panel-header"><h5>Profile</h5></div>
                <dl class="row mb-0" style="font-size:13px">
                    <dt class="col-sm-4">Name</dt><dd class="col-sm-8"><?= escape($customer['name']) ?></dd>
                    <dt class="col-sm-4">Email</dt><dd class="col-sm-8"><?= escape($customer['email']) ?></dd>
                    <dt class="col-sm-4">Phone</dt><dd class="col-sm-8"><?= escape($customer['phone'] ?: '—') ?></dd>
                    <dt class="col-sm-4">Joined</dt><dd class="col-sm-8"><?= escape(formatDateTime($customer['created_at'])) ?></dd>
                </dl>

                <form method="POST" class="mt-3"
                      onsubmit="return confirm('Change this account\'s status?')">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">
                    <button class="btn btn-sm <?= $customer['is_active'] ? 'btn-outline-danger' : 'btn-success' ?>">
                        <?= $customer['is_active'] ? 'Deactivate account' : 'Activate account' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="panel h-100">
                <div class="panel-header"><h5>Manual points adjustment</h5></div>
                <form method="POST" class="admin-form row g-2">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="adjust_points">
                    <input type="hidden" name="user_id" value="<?= (int)$customer['id'] ?>">

                    <div class="col-5">
                        <label class="form-label">Action</label>
                        <select name="direction" class="form-select" required>
                            <option value="add">Add points</option>
                            <option value="subtract">Subtract points</option>
                        </select>
                    </div>
                    <div class="col-7">
                        <label class="form-label">Points</label>
                        <input type="number" name="amount" class="form-control" min="1" max="100000" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Reason</label>
                        <input type="text" name="reason" class="form-control" maxlength="150" required>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-kr btn-sm">Apply adjustment</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="panel-header"><h5>Recent transactions</h5></div>
        <?php if (!$recentTransactions): ?>
            <div class="empty-state"><span class="empty-icon">⇄</span><strong>No transactions yet</strong></div>
        <?php else: ?>
            <div class="table-wrap"><table class="data-table">
                <thead><tr><th>Date</th><th>Type</th><th>Description</th><th class="num">Points</th></tr></thead>
                <tbody>
                <?php foreach ($recentTransactions as $t):
                    $plus = $t['type'] === 'earned' || ($t['type'] === 'adjustment' && (int)$t['points'] > 0); ?>
                    <tr>
                        <td><?= escape(formatDateTime($t['created_at'])) ?></td>
                        <td><?= statusBadge($t['type']) ?></td>
                        <td><?= escape($t['description']) ?></td>
                        <td class="num <?= $plus ? 'points-plus' : 'points-minus' ?>">
                            <?= $plus ? '+' : '−' ?><?= number_format(abs((int)$t['points'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table></div>
        <?php endif; ?>
    </div>

    <div class="row g-4">
        <div class="col-lg-6">
            <div class="panel h-100">
                <div class="panel-header"><h5>Recent redemptions</h5></div>
                <?php if (!$recentRedemptions): ?>
                    <div class="empty-state"><span class="empty-icon">🎁</span><strong>No redemptions yet</strong></div>
                <?php else: ?>
                    <div class="table-wrap"><table class="data-table">
                        <thead><tr><th>Reward</th><th>Code</th><th>Status</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentRedemptions as $r): ?>
                            <tr>
                                <td><?= escape($r['reward_name']) ?>
                                    <span class="cell-sub"><?= escape(formatDateTime($r['redeemed_at'])) ?></span></td>
                                <td><code><?= escape($r['redemption_code']) ?></code></td>
                                <td><?= statusBadge($r['status']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="panel h-100">
                <div class="panel-header"><h5>Recent scans</h5></div>
                <?php if (!$recentScans): ?>
                    <div class="empty-state"><span class="empty-icon">◷</span><strong>No scans yet</strong></div>
                <?php else: ?>
                    <div class="table-wrap"><table class="data-table">
                        <thead><tr><th>When</th><th>Result</th><th>Message</th></tr></thead>
                        <tbody>
                        <?php foreach ($recentScans as $s): ?>
                            <tr>
                                <td><?= escape(formatDateTime($s['scanned_at'])) ?></td>
                                <td><?= statusBadge($s['status']) ?></td>
                                <td><?= escape($s['message']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<?php else: ?>

    <div class="panel">
        <form method="GET" class="filter-bar">
            <input type="search" name="q" class="form-control search-input"
                   placeholder="Search by name, email or phone"
                   value="<?= escape($search) ?>" maxlength="100">
            <select name="status" class="form-select">
                <option value="">All statuses</option>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <button class="btn btn-kr">Search</button>
            <?php if ($search !== '' || $status !== ''): ?>
                <a href="customers.php" class="btn btn-outline-secondary btn-sm">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <div class="panel">
        <div class="panel-header">
            <h5>Customer list</h5>
            <small><?= number_format($totalRows) ?> customer<?= $totalRows === 1 ? '' : 's' ?> found</small>
        </div>

        <?php if (!$customers): ?>
            <div class="empty-state">
                <span class="empty-icon">♙</span>
                <strong>No customers found</strong>
                Try a different search or clear the filters.
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                    <tr>
                        <th>Customer</th><th class="d-none d-md-table-cell">Phone</th><th class="num">Points</th>
                        <th class="num d-none d-lg-table-cell">Scans</th><th class="num d-none d-lg-table-cell">Redemptions</th>
                        <th>Status</th><th class="d-none d-md-table-cell">Joined</th><th></th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td><strong><?= escape($c['name']) ?></strong>
                                <span class="cell-sub"><?= escape($c['email']) ?></span></td>
                            <td class="d-none d-md-table-cell"><?= escape($c['phone'] ?: '—') ?></td>
                            <td class="num"><strong><?= number_format((int)$c['points_balance']) ?></strong></td>
                            <td class="num d-none d-lg-table-cell"><?= (int)$c['scans'] ?></td>
                            <td class="num d-none d-lg-table-cell"><?= (int)$c['redemptions'] ?></td>
                            <td><?= statusBadge($c['is_active'] ? 'active' : 'inactive') ?></td>
                            <td class="d-none d-md-table-cell"><?= escape(date('d M Y', strtotime($c['created_at']))) ?></td>
                            <td><a class="btn btn-outline-primary btn-sm-kr btn-sm"
                                   href="customers.php?id=<?= (int)$c['id'] ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= renderPager($page, $totalPages) ?>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require '../includes/admin-footer.php'; ?>
