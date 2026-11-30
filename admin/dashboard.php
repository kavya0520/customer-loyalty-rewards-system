<?php

require_once '../config/bootstrap.php';

requireAdmin();

// Fetch dashboard statistics.
$totalProducts = (int)$pdo->query(
    "SELECT COUNT(*) FROM products"
)->fetchColumn();

$totalCustomers = (int)$pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'customer'"
)->fetchColumn();

$totalQrCodes = (int)$pdo->query(
    "SELECT COUNT(*) FROM qr_codes"
)->fetchColumn();

$redeemedQrCodes = (int)$pdo->query(
    "SELECT COUNT(*) FROM qr_codes WHERE status = 'redeemed'"
)->fetchColumn();

$totalPointsIssued = (int)$pdo->query(
    "SELECT COALESCE(SUM(points), 0)
     FROM point_transactions
     WHERE type = 'earned'"
)->fetchColumn();

$totalPointsRedeemed = (int)$pdo->query(
    "SELECT COALESCE(SUM(points), 0)
     FROM point_transactions
     WHERE type = 'redeemed'"
)->fetchColumn();

$failedScans = (int)$pdo->query(
    "SELECT COUNT(*) FROM scan_logs WHERE status = 'failed'"
)->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | Loyalty Club</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <link rel="stylesheet" href="../assets/css/admin.css">

</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->

    <?php require_once '../includes/admin-sidebar.php'; ?>


    <!-- MAIN CONTENT -->

    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <h4>Dashboard Overview</h4>
                <p>Welcome back, <?= escape($_SESSION['user']['name']) ?>!</p>
            </div>

            <div class="admin-profile">
                <div class="admin-avatar">A</div>
                <div>
                    <strong><?= escape($_SESSION['user']['name']) ?></strong>
                    <small>Administrator</small>
                </div>
            </div>

        </header>


        <section class="dashboard-content">

            <div class="dashboard-title">
                <h3>Overview</h3>
                <p>Here's what's happening with your loyalty program.</p>
            </div>


            <!-- STATISTICS CARDS -->

            <div class="stats-grid">

                <div class="stat-card">
                    <div class="stat-icon purple">▣</div>
                    <p>Total Products</p>
                    <h2><?= number_format($totalProducts) ?></h2>
                    <span>Registered products</span>
                </div>

                <div class="stat-card">
                    <div class="stat-icon pink">♙</div>
                    <p>Total Customers</p>
                    <h2><?= number_format($totalCustomers) ?></h2>
                    <span>Registered customers</span>
                </div>

                <div class="stat-card">
                    <div class="stat-icon blue">▤</div>
                    <p>QR Codes Generated</p>
                    <h2><?= number_format($totalQrCodes) ?></h2>
                    <span>Product QR codes</span>
                </div>

                <div class="stat-card">
                    <div class="stat-icon green">✓</div>
                    <p>QR Codes Redeemed</p>
                    <h2><?= number_format($redeemedQrCodes) ?></h2>
                    <span>Successfully redeemed</span>
                </div>

            </div>


            <!-- POINTS OVERVIEW -->

            <div class="section-heading">
                <h4>Rewards Overview</h4>
            </div>

            <div class="stats-grid">

                <div class="stat-card">
                    <div class="stat-icon orange">★</div>
                    <p>Total Points Issued</p>
                    <h2><?= number_format($totalPointsIssued) ?></h2>
                    <span>Points earned by customers</span>
                </div>

                <div class="stat-card">
                    <div class="stat-icon pink">♛</div>
                    <p>Total Points Redeemed</p>
                    <h2><?= number_format($totalPointsRedeemed) ?></h2>
                    <span>Points spent on rewards</span>
                </div>

                <div class="stat-card">
                    <div class="stat-icon red">!</div>
                    <p>Failed Scan Attempts</p>
                    <h2><?= number_format($failedScans) ?></h2>
                    <span>Attempts requiring monitoring</span>
                </div>

                <div class="stat-card">
                    <div class="stat-icon green">%</div>
                    <p>QR Redemption Rate</p>
                    <h2>
                        <?= $totalQrCodes > 0
                            ? number_format(($redeemedQrCodes / $totalQrCodes) * 100, 1) . '%'
                            : '0%' ?>
                    </h2>
                    <span>Redeemed QR codes / generated codes</span>
                </div>

            </div>


            <!-- QUICK ACTIONS -->

            <div class="section-heading">
                <h4>Quick Actions</h4>
            </div>

            <div class="quick-actions">

                <a href="products.php" class="action-card">
                    <span>＋</span>
                    <strong>Add Product</strong>
                    <small>Register a new product</small>
                </a>

                <a href="qr-management.php" class="action-card">
                    <span>▦</span>
                    <strong>Generate QR</strong>
                    <small>Create product QR codes</small>
                </a>

                <a href="customers.php" class="action-card">
                    <span>♙</span>
                    <strong>View Customers</strong>
                    <small>Manage customer accounts</small>
                </a>

                <a href="rewards.php" class="action-card">
                    <span>♛</span>
                    <strong>Manage Rewards</strong>
                    <small>Update reward catalogue</small>
                </a>
                
                <a href="redemptions.php" class="action-card">
    <span>◇</span>
    <strong>Manage Redemptions</strong>
    <small>View and manage customer reward requests</small>
</a>

            </div>

        </section>

    </main>

</div>

<script src="../assets/js/admin.js"></script>

</body>
</html>
