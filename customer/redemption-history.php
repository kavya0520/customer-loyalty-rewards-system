<?php

require_once '../config/bootstrap.php';
requireCustomer();

$userId = (int)$_SESSION['user']['id'];

// Fetch this customer's redemption history.
$stmt = $pdo->prepare("
    SELECT
        r.id,
        r.points_used,
        r.redemption_code,
        r.status,
        r.redeemed_at,
        rw.name AS reward_name,
        rw.image AS reward_image
    FROM redemptions r
    INNER JOIN rewards rw ON r.reward_id = rw.id
    WHERE r.user_id = ?
    ORDER BY r.redeemed_at DESC
");

$stmt->execute([$userId]);
$redemptions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count redemption statuses.
$pending = 0;
$fulfilled = 0;
$cancelled = 0;

foreach ($redemptions as $item) {
    if ($item['status'] === 'pending') {
        $pending++;
    } elseif ($item['status'] === 'fulfilled') {
        $fulfilled++;
    } elseif ($item['status'] === 'cancelled') {
        $cancelled++;
    }
}

function statusClass($status) {
    switch ($status) {
        case 'fulfilled':
            return 'status-fulfilled';
        case 'cancelled':
            return 'status-cancelled';
        default:
            return 'status-pending';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Redemption History | KiddoRewards</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            background: #f5f6fc;
            font-family: Arial, sans-serif;
        }

        .history-container {
            max-width: 1150px;
            margin: 45px auto;
            padding: 0 20px;
        }

        .page-heading {
            margin-bottom: 25px;
        }

        .page-heading h2 {
            font-weight: 700;
            color: #172554;
        }

        .page-heading p {
            color: #718096;
        }

        .summary-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 35px;
        }

        .summary-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .summary-card p {
            color: #718096;
            margin-bottom: 8px;
        }

        .summary-card h3 {
            font-size: 30px;
            font-weight: 700;
            margin: 0;
        }

        .pending-count { color: #f0a000; }
        .fulfilled-count { color: #159568; }
        .cancelled-count { color: #e63946; }

        .history-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            margin-bottom: 18px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.04);
        }

        .reward-name {
            font-size: 19px;
            font-weight: 700;
            color: #172554;
        }

        .reward-image {
            width: 85px;
            height: 85px;
            object-fit: contain;
            background: #f8f9fc;
            border-radius: 12px;
            padding: 5px;
        }

        .detail-label {
            color: #718096;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .detail-value {
            font-weight: 600;
            color: #172554;
        }

        .redemption-code {
            display: inline-block;
            padding: 8px 12px;
            background: #f0eaff;
            color: #7040d8;
            border-radius: 8px;
            font-weight: 700;
            font-size: 14px;
        }

        .status {
            display: inline-block;
            padding: 8px 15px;
            border-radius: 25px;
            font-size: 13px;
            font-weight: 700;
            text-transform: capitalize;
        }

        .status-pending {
            background: #fff3dc;
            color: #c47b00;
        }

        .status-fulfilled {
            background: #e4f7ef;
            color: #159568;
        }

        .status-cancelled {
            background: #ffe8e8;
            color: #dc3545;
        }

        .empty-state {
            background: white;
            padding: 60px 20px;
            border-radius: 16px;
            text-align: center;
        }

        .empty-state h4 {
            color: #172554;
            font-weight: 700;
        }

        .empty-state p {
            color: #718096;
        }

        @media (max-width: 768px) {
            .summary-grid {
                grid-template-columns: repeat(3, 1fr);
                gap: 10px;
            }

            .summary-card {
                padding: 14px 10px;
                text-align: center;
            }

            .history-card {
                padding: 18px;
            }

            .reward-image {
                width: 70px;
                height: 70px;
            }
        }
    </style>
</head>

<body>
<?php require_once '../includes/customer-navbar.php'; ?>
<div class="history-container">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 page-heading">
        <div>
            <h2>My Redemption History</h2>
            <p>Track all the rewards you have redeemed.</p>
        </div>
    </div>

    <!-- SUMMARY -->
    <div class="summary-grid">

        <div class="summary-card">
            <p>Pending</p>
            <h3 class="pending-count"><?= $pending ?></h3>
        </div>

        <div class="summary-card">
            <p>Fulfilled</p>
            <h3 class="fulfilled-count"><?= $fulfilled ?></h3>
        </div>

        <div class="summary-card">
            <p>Cancelled</p>
            <h3 class="cancelled-count"><?= $cancelled ?></h3>
        </div>

    </div>

    <h4 class="fw-bold mb-4">All My Redemptions</h4>

    <?php if (empty($redemptions)): ?>

        <div class="empty-state">
            <h4>No Redemptions Yet!</h4>
            <p>You haven't redeemed any rewards. Start collecting points!</p>

            <a href="rewards.php" class="btn btn-primary mt-2">
                Explore Rewards
            </a>
        </div>

    <?php else: ?>

        <?php foreach ($redemptions as $item): ?>

            <div class="history-card">

                <div class="row align-items-center g-3">

                    <div class="col-md-1 col-3">
                        <?php if (!empty($item['reward_image'])): ?>
                            <img
                                src="<?= escape(imageSrc($item['reward_image'])) ?>"
                                class="reward-image"
                                alt="<?= escape($item['reward_name']) ?>"
                            >
                        <?php else: ?>
                            <div class="reward-image d-flex align-items-center justify-content-center">
                                🎁
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="col-md-3 col-9">
                        <div class="detail-label">Reward</div>
                        <div class="reward-name">
                            <?= escape($item['reward_name']) ?>
                        </div>
                    </div>

                    <div class="col-md-3 col-12">
                        <div class="detail-label">Redemption Code</div>
                        <span class="redemption-code">
                            <?= escape($item['redemption_code']) ?>
                        </span>
                    </div>

                    <div class="col-md-2 col-6">
                        <div class="detail-label">Points Used</div>
                        <div class="detail-value">
                            <?= number_format((int)$item['points_used']) ?> points
                        </div>
                    </div>

                    <div class="col-md-1 col-6">
                        <div class="detail-label">Status</div>
                        <span class="status <?= statusClass($item['status']) ?>">
                            <?= escape($item['status']) ?>
                        </span>
                    </div>

                    <div class="col-md-2 col-12">
                        <div class="detail-label">Redeemed On</div>
                        <div class="detail-value">
                            <?= escape(date('d M Y', strtotime($item['redeemed_at']))) ?>
                        </div>
                        <small class="text-muted">
                            <?= escape(date('h:i A', strtotime($item['redeemed_at']))) ?>
                        </small>
                    </div>

                </div>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
