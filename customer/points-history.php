<?php

require_once '../config/bootstrap.php';

requireCustomer();

$userId = $_SESSION['user']['id'];

// Fetch customer details
$stmt = $pdo->prepare(
    "SELECT name, points_balance
     FROM users
     WHERE id = ? AND is_active = 1"
);
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}
// Transaction filter
$filter = $_GET['filter'] ?? 'all';

$allowedFilters = ['all', 'earned', 'redeemed', 'adjustment'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

// Fetch points transaction history
$sql = "SELECT
            pt.id,
            pt.type,
            pt.points,
            pt.description,
            pt.qr_code_id,
            pt.created_at,
            p.name AS product_name
        FROM point_transactions pt
        LEFT JOIN qr_codes q ON pt.qr_code_id = q.id
        LEFT JOIN products p ON q.product_id = p.id
        WHERE pt.user_id = ?";

$params = [$userId];

if ($filter !== 'all') {
    $sql .= " AND pt.type = ?";
    $params[] = $filter;
}

$sql .= " ORDER BY pt.created_at DESC, pt.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$transactions = $stmt->fetchAll();



// Calculate totals
$totalEarned = 0;
$totalRedeemed = 0;

foreach ($transactions as $transaction) {
    if ($transaction['type'] === 'earned') {
        $totalEarned += (int)$transaction['points'];
    } elseif ($transaction['type'] === 'redeemed') {
        $totalRedeemed += (int)$transaction['points'];
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Points History - KiddoRewards</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="bg-light">

<?php require_once '../includes/customer-navbar.php'; ?>

<div class="container mt-5">

    <h2>My Points History</h2>

    <p class="text-muted">
        Hello <?= escape($user['name']) ?>!
        Here is your loyalty points activity.
    </p>

    <!-- Summary Cards -->
    <div class="row g-3 mt-3">

        <div class="col-md-4">
            <div class="card shadow-sm p-4 h-100">
                <h6 class="text-muted">Available Points</h6>
                <h2 class="text-primary">
                    <?= number_format((int)$user['points_balance']) ?>
                </h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow-sm p-4 h-100">
                <h6 class="text-muted">Total Earned</h6>
                <h2 class="text-success">
                    +<?= number_format($totalEarned) ?>
                </h2>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow-sm p-4 h-100">
                <h6 class="text-muted">Total Redeemed</h6>
                <h2 class="text-danger">
                    -<?= number_format($totalRedeemed) ?>
                </h2>
            </div>
        </div>

    </div>

    <!-- Transaction Table -->
    <div class="card shadow-sm mt-4 p-4">

        <h5 class="mb-3">Transaction History</h5>
        <form method="GET" class="mb-3">
    <div class="row align-items-center">
        <div class="col-md-4">
            <label class="form-label">Filter Transactions</label>

            <select name="filter" class="form-select"
                    onchange="this.form.submit()">

                <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>
                    All Transactions
                </option>

                <option value="earned" <?= $filter === 'earned' ? 'selected' : '' ?>>
                    Points Earned
                </option>

                <option value="redeemed" <?= $filter === 'redeemed' ? 'selected' : '' ?>>
                    Points Redeemed
                </option>

                <option value="adjustment" <?= $filter === 'adjustment' ? 'selected' : '' ?>>
                    Adjustments
                </option>

            </select>
        </div>
    </div>
</form>
        <?php if (empty($transactions)): ?>

            <div class="text-center py-5">
                <h5>No transactions yet</h5>
                <p class="text-muted">
                    Scan a product QR code to start earning points!
                </p>
            </div>

        <?php else: ?>

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Description</th>
                            <th>Type</th>
                            <th>Points</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($transactions as $transaction): ?>

                        <tr>
                            <td>
                                <?= escape(date(
                                    'd M Y, h:i A',
                                    strtotime($transaction['created_at'])
                                )) ?>
                            </td>

                            <td>
                                <?= escape(
                                    $transaction['product_name']
                                    ?: $transaction['description']
                                    ?: 'Points transaction'
                                ) ?>
                            </td>

                            <td>
                                <?php if ($transaction['type'] === 'earned'): ?>
                                    <span class="badge bg-success">
                                        Earned
                                    </span>

                                <?php elseif ($transaction['type'] === 'redeemed'): ?>
                                    <span class="badge bg-danger">
                                        Redeemed
                                    </span>

                                <?php else: ?>
                                    <span class="badge bg-secondary">
                                        Adjustment
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td class="fw-bold <?= ($transaction['type'] === 'earned' || ((int)$transaction['points'] > 0 && $transaction['type'] === 'adjustment')) ? 'text-success' : 'text-danger' ?>">
                                <?php $isPlus = $transaction['type'] === 'earned' || ($transaction['type'] === 'adjustment' && (int)$transaction['points'] > 0); ?>
                                <?= $isPlus ? '+' : '−' ?><?= number_format(abs((int)$transaction['points'])) ?>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                    </tbody>
                </table>

            </div>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
