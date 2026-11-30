<?php

require_once '../config/bootstrap.php';
requireAdmin();

/** Run a query with no parameters and return a single value. */
$scalar = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();

/* ---------------- Headline numbers ---------------- */
$totalCustomers   = $scalar("SELECT COUNT(*) FROM users WHERE role = 'customer'");
$activeCustomers  = $scalar("SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_active = 1");
$totalProducts    = $scalar("SELECT COUNT(*) FROM products");
$totalQr          = $scalar("SELECT COUNT(*) FROM qr_codes");
$usedQr           = $scalar("SELECT COUNT(*) FROM qr_codes WHERE status = 'redeemed'");
$pointsIssued     = $scalar("SELECT COALESCE(SUM(points),0) FROM point_transactions WHERE type = 'earned'");
$pointsRedeemed   = $scalar("SELECT COALESCE(SUM(points),0) FROM point_transactions WHERE type = 'redeemed'");
$pointsOutstanding = $scalar("SELECT COALESCE(SUM(points_balance),0) FROM users WHERE role = 'customer'");
$scansOk          = $scalar("SELECT COUNT(*) FROM scan_logs WHERE status = 'success'");
$scansFailed      = $scalar("SELECT COUNT(*) FROM scan_logs WHERE status = 'failed'");
$scanTotal        = $scansOk + $scansFailed;
$scanSuccessRate  = $scanTotal > 0 ? round($scansOk / $scanTotal * 100) : 0;
$qrUsageRate      = $totalQr > 0 ? round($usedQr / $totalQr * 100) : 0;

$redemptionStatus = ['pending' => 0, 'fulfilled' => 0, 'cancelled' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) c FROM redemptions GROUP BY status") as $row) {
    $redemptionStatus[$row['status']] = (int)$row['c'];
}
$totalRedemptions = array_sum($redemptionStatus);

/* ---------------- Last 14 days activity ---------------- */
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $key = date('Y-m-d', strtotime("-$i day"));
    $days[$key] = ['label' => date('d M', strtotime($key)), 'ok' => 0, 'failed' => 0, 'earned' => 0, 'redeemed' => 0];
}
$since = array_key_first($days) . ' 00:00:00';

$stmt = $pdo->prepare(
    "SELECT DATE(scanned_at) d, status, COUNT(*) c FROM scan_logs
     WHERE scanned_at >= ? GROUP BY DATE(scanned_at), status"
);
$stmt->execute([$since]);
foreach ($stmt as $r) {
    if (isset($days[$r['d']])) {
        $days[$r['d']][$r['status'] === 'success' ? 'ok' : 'failed'] = (int)$r['c'];
    }
}

$stmt = $pdo->prepare(
    "SELECT DATE(created_at) d, type, SUM(points) p FROM point_transactions
     WHERE created_at >= ? AND type IN ('earned','redeemed') GROUP BY DATE(created_at), type"
);
$stmt->execute([$since]);
foreach ($stmt as $r) {
    if (isset($days[$r['d']])) {
        $days[$r['d']][$r['type']] = (int)$r['p'];
    }
}

$chartData = [
    'labels'    => array_column($days, 'label'),
    'scansOk'   => array_column($days, 'ok'),
    'scansBad'  => array_column($days, 'failed'),
    'earned'    => array_column($days, 'earned'),
    'redeemed'  => array_column($days, 'redeemed'),
    'redemptionStatus' => array_values($redemptionStatus),
];

/* ---------------- Rankings ---------------- */
$topProducts = $pdo->query(
    "SELECT p.name, COUNT(*) AS claims, SUM(t.points) AS points
     FROM point_transactions t
     INNER JOIN qr_codes q ON q.id = t.qr_code_id
     INNER JOIN products p ON p.id = q.product_id
     WHERE t.type = 'earned'
     GROUP BY p.id, p.name ORDER BY claims DESC, points DESC LIMIT 5"
)->fetchAll();

$topCustomers = $pdo->query(
    "SELECT u.id, u.name, u.points_balance,
            COALESCE(SUM(CASE WHEN t.type = 'earned' THEN t.points END), 0) AS earned
     FROM users u LEFT JOIN point_transactions t ON t.user_id = u.id
     WHERE u.role = 'customer'
     GROUP BY u.id, u.name, u.points_balance
     HAVING earned > 0 ORDER BY earned DESC LIMIT 5"
)->fetchAll();

$popularRewards = $pdo->query(
    "SELECT rw.name, COUNT(r.id) AS times_redeemed, rw.stock
     FROM rewards rw LEFT JOIN redemptions r ON r.reward_id = rw.id
     GROUP BY rw.id, rw.name, rw.stock ORDER BY times_redeemed DESC, rw.name LIMIT 5"
)->fetchAll();

$batches = $pdo->query(
    "SELECT COALESCE(q.batch_number, '(no batch)') AS batch, p.name AS product,
            COUNT(*) AS total, SUM(q.status = 'redeemed') AS used
     FROM qr_codes q INNER JOIN products p ON p.id = q.product_id
     GROUP BY q.batch_number, p.id, p.name ORDER BY MAX(q.id) DESC LIMIT 8"
)->fetchAll();

$failureReasons = $pdo->query(
    "SELECT message, COUNT(*) AS c FROM scan_logs
     WHERE status = 'failed' GROUP BY message ORDER BY c DESC LIMIT 5"
)->fetchAll();

/* ---------------- Ledger check (balance vs history) ---------------- */
$ledgerIssues = $pdo->query(
    "SELECT u.id, u.name, u.points_balance,
            COALESCE(SUM(CASE WHEN t.type = 'earned'     THEN t.points END), 0)
          - COALESCE(SUM(CASE WHEN t.type = 'redeemed'   THEN t.points END), 0)
          + COALESCE(SUM(CASE WHEN t.type = 'adjustment' THEN t.points END), 0) AS ledger
     FROM users u LEFT JOIN point_transactions t ON t.user_id = u.id
     WHERE u.role = 'customer'
     GROUP BY u.id, u.name, u.points_balance
     HAVING ledger <> u.points_balance"
)->fetchAll();

/** Helper for bar rows: width as a percentage of the maximum value. */
$pct = fn(int $v, int $max) => $max > 0 ? max(2, (int)round($v / $max * 100)) : 0;

$pageTitle = 'Reports';
$pageSubtitle = 'Statistics and summaries for the loyalty program.';
$extraFoot = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>'
    . '<script>window.REPORT_DATA = ' . json_encode($chartData, JSON_HEX_TAG | JSON_HEX_AMP) . ';</script>'
    . '<script src="../assets/js/reports.js"></script>';
require '../includes/admin-header.php';
?>

<div class="summary-grid">
    <div class="summary-chip"><p>Customers</p><h3><?= number_format($totalCustomers) ?></h3>
        <span class="cell-sub"><?= number_format($activeCustomers) ?> active</span></div>
    <div class="summary-chip"><p>Points issued</p><h3 class="points-plus"><?= number_format($pointsIssued) ?></h3></div>
    <div class="summary-chip"><p>Points redeemed</p><h3 class="points-minus"><?= number_format($pointsRedeemed) ?></h3></div>
    <div class="summary-chip"><p>Points outstanding</p><h3><?= number_format($pointsOutstanding) ?></h3>
        <span class="cell-sub">Sum of customer balances</span></div>
    <div class="summary-chip"><p>QR codes used</p><h3><?= $qrUsageRate ?>%</h3>
        <span class="cell-sub"><?= number_format($usedQr) ?> of <?= number_format($totalQr) ?></span></div>
    <div class="summary-chip"><p>Scan success rate</p><h3><?= $scanSuccessRate ?>%</h3>
        <span class="cell-sub"><?= number_format($scansFailed) ?> failed of <?= number_format($scanTotal) ?></span></div>
    <div class="summary-chip"><p>Redemptions</p><h3><?= number_format($totalRedemptions) ?></h3>
        <span class="cell-sub"><?= $redemptionStatus['pending'] ?> pending</span></div>
    <div class="summary-chip"><p>Products</p><h3><?= number_format($totalProducts) ?></h3></div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="panel h-100">
            <div class="panel-header"><h5>Scans — last 14 days</h5></div>
            <div style="height:280px"><canvas id="scansChart"></canvas></div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="panel h-100">
            <div class="panel-header"><h5>Redemption status</h5></div>
            <?php if ($totalRedemptions === 0): ?>
                <div class="empty-state"><span class="empty-icon">🎁</span><strong>No redemptions yet</strong></div>
            <?php else: ?>
                <div style="height:280px"><canvas id="redemptionChart"></canvas></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-header"><h5>Points earned vs redeemed — last 14 days</h5></div>
    <div style="height:280px"><canvas id="pointsChart"></canvas></div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-header"><h5>Top products by claims</h5></div>
            <?php if (!$topProducts): ?>
                <div class="empty-state"><strong>No claimed products yet</strong></div>
            <?php else: $max = (int)$topProducts[0]['claims']; foreach ($topProducts as $p): ?>
                <div class="bar-row">
                    <span class="bar-label" title="<?= escape($p['name']) ?>"><?= escape($p['name']) ?></span>
                    <div class="bar-track"><div class="bar-fill" style="width:<?= $pct((int)$p['claims'], $max) ?>%"></div></div>
                    <span class="bar-value"><?= (int)$p['claims'] ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-header"><h5>Most popular rewards</h5></div>
            <?php if (!$popularRewards): ?>
                <div class="empty-state"><strong>No rewards yet</strong></div>
            <?php else: $max = max(1, (int)$popularRewards[0]['times_redeemed']); foreach ($popularRewards as $r): ?>
                <div class="bar-row">
                    <span class="bar-label" title="<?= escape($r['name']) ?>"><?= escape($r['name']) ?></span>
                    <div class="bar-track"><div class="bar-fill orange" style="width:<?= $pct((int)$r['times_redeemed'], $max) ?>%"></div></div>
                    <span class="bar-value"><?= (int)$r['times_redeemed'] ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-header"><h5>Top customers by points earned</h5></div>
            <?php if (!$topCustomers): ?>
                <div class="empty-state"><strong>No points earned yet</strong></div>
            <?php else: ?>
                <div class="table-wrap"><table class="data-table">
                    <thead><tr><th>Customer</th><th class="num">Earned</th><th class="num">Balance</th></tr></thead>
                    <tbody>
                    <?php foreach ($topCustomers as $c): ?>
                        <tr>
                            <td><a class="text-decoration-none" href="customers.php?id=<?= (int)$c['id'] ?>"><?= escape($c['name']) ?></a></td>
                            <td class="num points-plus"><?= number_format((int)$c['earned']) ?></td>
                            <td class="num"><?= number_format((int)$c['points_balance']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-header"><h5>QR batch usage</h5></div>
            <?php if (!$batches): ?>
                <div class="empty-state"><strong>No QR codes generated yet</strong></div>
            <?php else: ?>
                <div class="table-wrap"><table class="data-table">
                    <thead><tr><th>Batch</th><th>Product</th><th class="num">Used / Total</th></tr></thead>
                    <tbody>
                    <?php foreach ($batches as $b): ?>
                        <tr>
                            <td><?= escape($b['batch']) ?></td>
                            <td><?= escape($b['product']) ?></td>
                            <td class="num"><?= (int)$b['used'] ?> / <?= (int)$b['total'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-header"><h5>Why scans fail</h5></div>
            <?php if (!$failureReasons): ?>
                <div class="empty-state"><strong>No failed scans</strong>Everything is scanning correctly.</div>
            <?php else: $max = (int)$failureReasons[0]['c']; foreach ($failureReasons as $f): ?>
                <div class="bar-row">
                    <span class="bar-label" title="<?= escape($f['message']) ?>"><?= escape($f['message']) ?></span>
                    <div class="bar-track"><div class="bar-fill orange" style="width:<?= $pct((int)$f['c'], $max) ?>%"></div></div>
                    <span class="bar-value"><?= (int)$f['c'] ?></span>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="panel h-100">
            <div class="panel-header"><h5>Balance check</h5>
                <small>Stored balance vs transaction history</small></div>
            <?php if (!$ledgerIssues): ?>
                <div class="empty-state"><span class="empty-icon">✅</span>
                    <strong>All balances match</strong>Every customer balance equals earned − redeemed ± adjustments.</div>
            <?php else: ?>
                <div class="table-wrap"><table class="data-table">
                    <thead><tr><th>Customer</th><th class="num">Balance</th><th class="num">History</th><th class="num">Difference</th></tr></thead>
                    <tbody>
                    <?php foreach ($ledgerIssues as $l): $diff = (int)$l['points_balance'] - (int)$l['ledger']; ?>
                        <tr>
                            <td><a class="text-decoration-none" href="customers.php?id=<?= (int)$l['id'] ?>"><?= escape($l['name']) ?></a></td>
                            <td class="num"><?= number_format((int)$l['points_balance']) ?></td>
                            <td class="num"><?= number_format((int)$l['ledger']) ?></td>
                            <td class="num points-minus"><?= ($diff > 0 ? '+' : '') . number_format($diff) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <small class="text-muted">Fix a difference with a manual adjustment on the customer's page.</small>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require '../includes/admin-footer.php'; ?>
