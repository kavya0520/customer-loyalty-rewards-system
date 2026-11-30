<?php

require_once '../config/bootstrap.php';
requireAdmin();

$search  = getString('q');
$status  = getString('status', 10);
$from    = getString('from', 10);
$to      = getString('to', 10);
$perPage = 15;
$page    = currentPage();

if (!in_array($status, ['success', 'failed'], true)) {
    $status = '';
}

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
    $where[] = '(u.name LIKE ? OR u.email LIKE ? OR s.message LIKE ? OR s.ip_address LIKE ? OR p.name LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}
if ($status !== '') {
    $where[] = 's.status = ?';
    $params[] = $status;
}
if ($from !== '') {
    $where[] = 's.scanned_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 's.scanned_at <= ?';
    $params[] = $to . ' 23:59:59';
}
$whereSql = implode(' AND ', $where);

$from_sql = "FROM scan_logs s
             LEFT JOIN users u ON u.id = s.user_id
             LEFT JOIN qr_codes q ON q.id = s.qr_code_id
             LEFT JOIN products p ON p.id = q.product_id";

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_rows,
            COALESCE(SUM(s.status = 'success'), 0) AS ok,
            COALESCE(SUM(s.status = 'failed'), 0) AS bad
     $from_sql WHERE $whereSql"
);
$stmt->execute($params);
$summary = $stmt->fetch();

$totalRows  = (int)$summary['total_rows'];
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page   = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT s.id, s.status, s.message, s.ip_address, s.scanned_at, s.qr_code_id,
            u.id AS customer_id, u.name AS customer_name, u.email AS customer_email,
            p.name AS product_name, q.batch_number
     $from_sql
     WHERE $whereSql
     ORDER BY s.id DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$pageTitle = 'Scan Logs';
$pageSubtitle = 'Every QR scan attempt, successful or failed.';
require '../includes/admin-header.php';
?>

<div class="summary-grid">
    <div class="summary-chip"><p>Total scans</p><h3><?= number_format($totalRows) ?></h3></div>
    <div class="summary-chip"><p>Successful</p><h3 class="points-plus"><?= number_format((int)$summary['ok']) ?></h3></div>
    <div class="summary-chip"><p>Failed</p><h3 class="points-minus"><?= number_format((int)$summary['bad']) ?></h3></div>
</div>

<div class="panel">
    <form method="GET" class="filter-bar">
        <input type="search" name="q" class="form-control search-input" maxlength="100"
               placeholder="Search customer, product, message or IP" value="<?= escape($search) ?>">
        <select name="status" class="form-select">
            <option value="">All results</option>
            <option value="success" <?= $status === 'success' ? 'selected' : '' ?>>Successful</option>
            <option value="failed" <?= $status === 'failed' ? 'selected' : '' ?>>Failed</option>
        </select>
        <input type="date" name="from" class="form-control" value="<?= escape($from) ?>" aria-label="From date">
        <input type="date" name="to" class="form-control" value="<?= escape($to) ?>" aria-label="To date">
        <button class="btn btn-kr">Filter</button>
        <?php if ($search !== '' || $status !== '' || $from !== '' || $to !== ''): ?>
            <a href="scan-logs.php" class="btn btn-outline-secondary btn-sm">Clear</a>
        <?php endif; ?>
    </form>
</div>

<div class="panel">
    <?php if (!$logs): ?>
        <div class="empty-state">
            <span class="empty-icon">◷</span>
            <strong>No scans found</strong>
            Scan attempts will be listed here as customers use their QR codes.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr><th>Date &amp; time</th><th>Customer</th><th>Product / QR</th><th>Result</th><th>Message</th><th>IP address</th></tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td><?= escape(formatDateTime($l['scanned_at'])) ?></td>
                        <td>
                            <?php if ($l['customer_id']): ?>
                                <a href="customers.php?id=<?= (int)$l['customer_id'] ?>" class="text-decoration-none">
                                    <strong><?= escape($l['customer_name']) ?></strong></a>
                                <span class="cell-sub"><?= escape($l['customer_email']) ?></span>
                            <?php else: ?>
                                <span class="text-muted">Unknown / deleted</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($l['qr_code_id']): ?>
                                <?= escape($l['product_name'] ?? 'Product') ?>
                                <span class="cell-sub">QR #<?= (int)$l['qr_code_id'] ?>
                                    <?= $l['batch_number'] ? ' · ' . escape($l['batch_number']) : '' ?></span>
                            <?php else: ?>
                                <span class="text-muted">No matching QR</span>
                            <?php endif; ?>
                        </td>
                        <td><?= statusBadge($l['status']) ?></td>
                        <td><?= escape($l['message']) ?></td>
                        <td><?= escape($l['ip_address'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= renderPager($page, $totalPages) ?>
    <?php endif; ?>
</div>

<?php require '../includes/admin-footer.php'; ?>
