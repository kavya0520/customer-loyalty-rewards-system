<?php

require_once '../config/bootstrap.php';
requireAdmin();

$search  = getString('q');
$type    = getString('type', 12);
$from    = getString('from', 10);
$to      = getString('to', 10);
$perPage = 15;
$page    = currentPage();

if (!in_array($type, ['earned', 'redeemed', 'adjustment'], true)) {
    $type = '';
}

// Accept only real YYYY-MM-DD dates.
$validDate = function (string $d): bool {
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
};
if (!$validDate($from)) { $from = ''; }
if (!$validDate($to))   { $to = ''; }

$where  = ['1 = 1'];
$params = [];

if ($search !== '') {
    $like = '%' . addcslashes($search, '%_\\') . '%';
    $where[] = '(u.name LIKE ? OR u.email LIKE ? OR t.description LIKE ?)';
    array_push($params, $like, $like, $like);
}
if ($type !== '') {
    $where[] = 't.type = ?';
    $params[] = $type;
}
if ($from !== '') {
    $where[] = 't.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 't.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$whereSql = implode(' AND ', $where);

// Totals for the filtered set (adjustments are signed).
$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_rows,
            COALESCE(SUM(CASE WHEN t.type = 'earned'     THEN t.points END), 0) AS earned,
            COALESCE(SUM(CASE WHEN t.type = 'redeemed'   THEN t.points END), 0) AS redeemed,
            COALESCE(SUM(CASE WHEN t.type = 'adjustment' THEN t.points END), 0) AS adjusted
     FROM point_transactions t
     INNER JOIN users u ON u.id = t.user_id
     WHERE $whereSql"
);
$stmt->execute($params);
$summary = $stmt->fetch();

$totalRows  = (int)$summary['total_rows'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT t.id, t.type, t.points, t.description, t.qr_code_id, t.created_at,
            u.id AS customer_id, u.name AS customer_name, u.email AS customer_email
     FROM point_transactions t
     INNER JOIN users u ON u.id = t.user_id
     WHERE $whereSql
     ORDER BY t.id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

$pageTitle = 'Transactions';
$pageSubtitle = 'Earned, redeemed and adjusted points across all customers.';
require '../includes/admin-header.php';
?>

<div class="summary-grid">
    <div class="summary-chip"><p>Transactions</p><h3><?= number_format($totalRows) ?></h3></div>
    <div class="summary-chip"><p>Points earned</p><h3 class="points-plus"><?= number_format((int)$summary['earned']) ?></h3></div>
    <div class="summary-chip"><p>Points redeemed</p><h3 class="points-minus"><?= number_format((int)$summary['redeemed']) ?></h3></div>
    <div class="summary-chip"><p>Net adjustments</p><h3><?= ((int)$summary['adjusted'] > 0 ? '+' : '') . number_format((int)$summary['adjusted']) ?></h3></div>
</div>

<div class="panel">
    <form method="GET" class="filter-bar">
        <input type="search" name="q" class="form-control search-input" maxlength="100"
               placeholder="Search customer or description" value="<?= escape($search) ?>">
        <select name="type" class="form-select">
            <option value="">All types</option>
            <?php foreach (['earned' => 'Earned', 'redeemed' => 'Redeemed', 'adjustment' => 'Adjustment'] as $v => $l): ?>
                <option value="<?= $v ?>" <?= $type === $v ? 'selected' : '' ?>><?= $l ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="from" class="form-control" value="<?= escape($from) ?>" aria-label="From date">
        <input type="date" name="to" class="form-control" value="<?= escape($to) ?>" aria-label="To date">
        <button class="btn btn-kr">Filter</button>
        <?php if ($search !== '' || $type !== '' || $from !== '' || $to !== ''): ?>
            <a href="transactions.php" class="btn btn-outline-secondary btn-sm">Clear</a>
        <?php endif; ?>
    </form>
</div>

<div class="panel">
    <?php if (!$transactions): ?>
        <div class="empty-state">
            <span class="empty-icon">⇄</span>
            <strong>No transactions found</strong>
            Points activity will appear here once customers scan QR codes or redeem rewards.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr><th>#</th><th>Date</th><th>Customer</th><th>Type</th><th>Description</th><th class="num">Points</th></tr>
                </thead>
                <tbody>
                <?php foreach ($transactions as $t):
                    $plus = $t['type'] === 'earned' || ($t['type'] === 'adjustment' && (int)$t['points'] > 0); ?>
                    <tr>
                        <td><?= (int)$t['id'] ?></td>
                        <td><?= escape(formatDateTime($t['created_at'])) ?></td>
                        <td>
                            <a href="customers.php?id=<?= (int)$t['customer_id'] ?>" class="text-decoration-none">
                                <strong><?= escape($t['customer_name']) ?></strong></a>
                            <span class="cell-sub"><?= escape($t['customer_email']) ?></span>
                        </td>
                        <td><?= statusBadge($t['type']) ?></td>
                        <td><?= escape($t['description']) ?>
                            <?php if ($t['qr_code_id']): ?>
                                <span class="cell-sub">QR code #<?= (int)$t['qr_code_id'] ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="num <?= $plus ? 'points-plus' : 'points-minus' ?>">
                            <?= $plus ? '+' : '−' ?><?= number_format(abs((int)$t['points'])) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= renderPager($page, $totalPages) ?>
    <?php endif; ?>
</div>

<?php require '../includes/admin-footer.php'; ?>
