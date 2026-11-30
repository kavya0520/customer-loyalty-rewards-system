<?php

require_once '../config/bootstrap.php';

requireAdmin();

/* Update redemption status */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $redemptionId = filter_input(
        INPUT_POST,
        'redemption_id',
        FILTER_VALIDATE_INT
    );

    $newStatus = $_POST['status'] ?? '';

    if (!$redemptionId || !in_array($newStatus, ['fulfilled', 'cancelled'], true)) {
        $_SESSION['redemption_message'] = [
            'type' => 'danger',
            'text' => 'Invalid redemption request.'
        ];

        header('Location: redemptions.php');
        exit;
    }

    try {

        $stmt = $pdo->prepare(
            "UPDATE redemptions
             SET status = ?
             WHERE id = ? AND status = 'pending'"
        );

        $stmt->execute([$newStatus, $redemptionId]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception(
                'This redemption has already been processed or does not exist.'
            );
        }

        $_SESSION['redemption_message'] = [
            'type' => 'success',
            'text' => 'Redemption status updated successfully.'
        ];

    } catch (Throwable $e) {

        $_SESSION['redemption_message'] = [
            'type' => 'danger',
            'text' => $e->getMessage()
        ];
    }

    header('Location: redemptions.php');
    exit;
}


/* Fetch all redemptions */
$stmt = $pdo->query(
    "SELECT
        r.id,
        r.user_id,
        r.reward_id,
        r.points_used,
        r.redemption_code,
        r.status,
        r.redeemed_at,
        u.name AS customer_name,
        u.email AS customer_email,
        rw.name AS reward_name
     FROM redemptions r
     INNER JOIN users u ON r.user_id = u.id
     INNER JOIN rewards rw ON r.reward_id = rw.id
     ORDER BY r.id DESC"
);

$redemptions = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* Statistics */
$pendingCount = 0;
$fulfilledCount = 0;
$cancelledCount = 0;

foreach ($redemptions as $redemption) {

    if ($redemption['status'] === 'pending') {
        $pendingCount++;
    } elseif ($redemption['status'] === 'fulfilled') {
        $fulfilledCount++;
    } elseif ($redemption['status'] === 'cancelled') {
        $cancelledCount++;
    }
}


/* Flash message */
$message = $_SESSION['redemption_message'] ?? null;
unset($_SESSION['redemption_message']);

/* Optional status filter (?status=pending|fulfilled|cancelled) */
$statusFilter = getString('status', 10);
if (!in_array($statusFilter, ['pending', 'fulfilled', 'cancelled'], true)) {
    $statusFilter = '';
}
$visibleRedemptions = $statusFilter === ''
    ? $redemptions
    : array_values(array_filter($redemptions, fn($r) => $r['status'] === $statusFilter));

$pageTitle = 'Redemptions';
$pageSubtitle = 'Review customer reward requests and update their status.';
require '../includes/admin-header.php';

// This page keeps its own flash key from the original implementation.
if ($message) {
    $type = in_array($message['type'], ['success', 'danger', 'warning', 'info'], true) ? $message['type'] : 'info';
    echo '<div class="alert alert-' . $type . ' alert-dismissible fade show">'
        . escape($message['text'])
        . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
}
?>

<div class="summary-grid">
    <div class="summary-chip"><p>Pending</p><h3 style="color:#b5730d"><?= $pendingCount ?></h3></div>
    <div class="summary-chip"><p>Fulfilled</p><h3 class="points-plus"><?= $fulfilledCount ?></h3></div>
    <div class="summary-chip"><p>Cancelled</p><h3 class="points-minus"><?= $cancelledCount ?></h3></div>
</div>

<div class="alert alert-info" style="font-size:13px">
    <strong>Note:</strong> cancelling a redemption only changes its status. Refunding points and
    restoring reward stock is intentionally not part of this version.
</div>

<div class="panel">
    <div class="panel-header">
        <h5>Redemption requests</h5>
        <div class="filter-bar">
            <?php foreach (['' => 'All', 'pending' => 'Pending', 'fulfilled' => 'Fulfilled', 'cancelled' => 'Cancelled'] as $v => $label): ?>
                <a href="redemptions.php<?= $v !== '' ? '?status=' . $v : '' ?>"
                   class="btn btn-sm <?= $statusFilter === $v ? 'btn-kr' : 'btn-outline-secondary' ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!$visibleRedemptions): ?>
        <div class="empty-state">
            <span class="empty-icon">🎁</span>
            <strong>No redemption requests<?= $statusFilter !== '' ? ' with this status' : '' ?></strong>
            Requests appear here when customers redeem rewards.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table table-stack">
                <thead>
                <tr><th>Code</th><th>Customer</th><th>Reward</th><th class="num">Points</th>
                    <th>Requested</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                <?php foreach ($visibleRedemptions as $r): ?>
                    <tr>
                        <td data-label="Code"><code><?= escape($r['redemption_code']) ?></code></td>
                        <td data-label="Customer"><a class="text-decoration-none" href="customers.php?id=<?= (int)$r['user_id'] ?>">
                                <strong><?= escape($r['customer_name']) ?></strong></a>
                            <span class="cell-sub"><?= escape($r['customer_email']) ?></span></td>
                        <td data-label="Reward"><?= escape($r['reward_name']) ?></td>
                        <td class="num" data-label="Points"><?= number_format((int)$r['points_used']) ?></td>
                        <td data-label="Requested"><?= escape(formatDateTime($r['redeemed_at'])) ?></td>
                        <td data-label="Status"><?= statusBadge($r['status']) ?></td>
                        <td data-label="Action">
                            <?php if ($r['status'] === 'pending'): ?>
                                <div class="d-flex gap-2">
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                        <input type="hidden" name="redemption_id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="status" value="fulfilled">
                                        <button class="btn btn-success btn-sm">Fulfil</button>
                                    </form>
                                    <form method="POST" onsubmit="return confirm('Cancel this redemption? Points and stock are NOT refunded.')">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                        <input type="hidden" name="redemption_id" value="<?= (int)$r['id'] ?>">
                                        <input type="hidden" name="status" value="cancelled">
                                        <button class="btn btn-outline-danger btn-sm">Cancel</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require '../includes/admin-footer.php'; ?>
