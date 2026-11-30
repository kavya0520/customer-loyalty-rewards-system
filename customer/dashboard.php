<?php

require_once '../config/bootstrap.php';

requireCustomer();

$userId = $_SESSION['user']['id'];

// Fetch current customer information.
$stmt = $pdo->prepare(
    "SELECT name, email, points_balance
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

// Lifetime totals.
$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN type = 'earned'   THEN points END), 0) AS earned,
        COALESCE(SUM(CASE WHEN type = 'redeemed' THEN points END), 0) AS redeemed
     FROM point_transactions WHERE user_id = ?"
);
$stmt->execute([$userId]);
$totals = $stmt->fetch();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM redemptions WHERE user_id = ? AND status = 'pending'");
$stmt->execute([$userId]);
$pendingRedemptions = (int)$stmt->fetchColumn();

// Recent activity.
$stmt = $pdo->prepare(
    "SELECT type, points, description, created_at
     FROM point_transactions WHERE user_id = ?
     ORDER BY id DESC LIMIT 5"
);
$stmt->execute([$userId]);
$recent = $stmt->fetchAll();

// Progress towards the next reward the customer cannot afford yet.
$stmt = $pdo->prepare(
    "SELECT name, points_required FROM rewards
     WHERE is_active = 1 AND stock > 0 AND points_required > ?
     ORDER BY points_required ASC LIMIT 1"
);
$stmt->execute([(int)$user['points_balance']]);
$nextReward = $stmt->fetch();

$progress = $nextReward
    ? min(100, (int)floor((int)$user['points_balance'] / (int)$nextReward['points_required'] * 100))
    : 100;

$points = (int)$user['points_balance'];
$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim($user['name']))[0];

// Fun "level" based on lifetime points earned.
$lifetime = (int)$totals['earned'];
$levels = [[0, 'Toy Explorer', '🧸'], [50, 'Block Builder', '🧱'], [150, 'Puzzle Pro', '🧩'], [400, 'Rocket Racer', '🚀'], [1000, 'Toy Legend', '👑']];
$level = $levels[0];
foreach ($levels as $l) { if ($lifetime >= $l[0]) { $level = $l; } }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Home - KiddoRewards</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<?php require_once '../includes/customer-navbar.php'; ?>

<div class="container py-4 py-md-5" style="max-width: 1080px;">

    <!-- HERO: points + the Scan button -->
    <section class="hero reveal">
        <span class="shape s1"></span><span class="shape s2"></span><span class="shape s3"></span>

        <div class="row align-items-center g-4 position-relative">
            <div class="col-lg-6">
                <span class="hero-chip"><?= escape($level[2]) ?> <?= escape($level[1]) ?></span>
                <h2 class="mt-3 mb-1" style="font-size: 26px;"><?= escape($greeting) ?>, <?= escape($firstName) ?>! 👋</h2>
                <p class="mb-2">Your reward points</p>
                <div class="hero-points">
                    <span data-count="<?= $points ?>"><?= number_format($points) ?></span>
                    <span style="font-size:.28em;color:var(--ink);-webkit-text-stroke:0;text-shadow:none;">PTS</span>
                </div>
            </div>

            <div class="col-lg-6">
                <!-- ★ Scan button, available right after login -->
                <a href="scan.php" class="scan-cta" data-tilt>
                    <span class="scan-ico">📷</span>
                    <span>
                        <strong>Scan a QR code</strong>
                        <small>Point your camera at the code in the toy box</small>
                    </span>
                    <span class="arrow">➜</span>
                </a>

                <?php if ($nextReward): ?>
                    <div class="mt-3">
                        <small><strong><?= number_format((int)$nextReward['points_required'] - $points) ?> more points</strong>
                        to unlock <strong><?= escape($nextReward['name']) ?></strong></small>
                        <div class="progress mt-2"  role="progressbar"
                             aria-valuenow="<?= $progress ?>" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" data-width="<?= $progress ?>" style="width: <?= $progress ?>%"></div>
                        </div>
                    </div>
                <?php else: ?>
                    <p class="mt-3 mb-0 small">You can afford every reward right now. 🎉 <a href="rewards.php" class="text-decoration-underline">Pick one!</a></p>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- STAT TILES -->
    <div class="row g-3 mt-2">
        <div class="col-4 reveal">
            <div class="stat-tile stat-green" data-tilt>
                <small>Earned</small>
                <h3><span data-count="<?= (int)$totals['earned'] ?>" data-prefix="+"><?= number_format((int)$totals['earned']) ?></span></h3>
                <span class="emoji">🌟</span>
            </div>
        </div>
        <div class="col-4 reveal">
            <div class="stat-tile stat-red" data-tilt>
                <small>Spent</small>
                <h3><span data-count="<?= (int)$totals['redeemed'] ?>" data-prefix="−"><?= number_format((int)$totals['redeemed']) ?></span></h3>
                <span class="emoji">🎁</span>
            </div>
        </div>
        <div class="col-4 reveal">
            <a href="redemption-history.php" class="text-decoration-none">
                <div class="stat-tile stat-blue" data-tilt>
                    <small>Pending</small>
                    <h3><?= $pendingRedemptions ?></h3>
                    <span class="emoji">⏳</span>
                </div>
            </a>
        </div>
    </div>

    <div class="row g-4 mt-1">

        <!-- Recent activity -->
        <div class="col-lg-7">
            <div class="page-card h-100 reveal">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h4 class="mb-0">Recent activity</h4>
                    <a href="points-history.php" class="btn btn-outline-primary btn-sm">View all</a>
                </div>

                <?php if (!$recent): ?>
                    <div class="empty-state">
                        <span class="empty-icon">📷</span>
                        <strong>No activity yet</strong>
                        Tap <b>Scan</b> and scan the QR code inside your toy box to earn your first points!
                    </div>
                <?php else: ?>
                    <?php foreach ($recent as $t):
                        $plus = $t['type'] === 'earned' || ($t['type'] === 'adjustment' && (int)$t['points'] > 0); ?>
                        <div class="activity-item">
                            <span class="activity-ico <?= $plus ? 'ico-plus' : 'ico-minus' ?>"><?= $plus ? '⭐' : '🎁' ?></span>
                            <div class="flex-grow-1">
                                <div class="fw-bold"><?= escape($t['description'] ?: 'Points transaction') ?></div>
                                <small class="text-muted"><?= escape(date('d M Y, h:i A', strtotime($t['created_at']))) ?></small>
                            </div>
                            <strong class="<?= $plus ? 'text-success' : 'text-danger' ?>" style="font-family:'Baloo 2';font-size:20px;">
                                <?= $plus ? '+' : '−' ?><?= number_format(abs((int)$t['points'])) ?>
                            </strong>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- How it works -->
        <div class="col-lg-5">
            <div class="page-card h-100 reveal">
                <h4>How to earn points</h4>
                <div class="step-pill"><span class="n">1</span><p>Buy a KiddoRewards toy and find the QR code in the box.</p></div>
                <div class="step-pill"><span class="n">2</span><p>Tap <b>Scan</b> and point your camera at it.</p></div>
                <div class="step-pill"><span class="n">3</span><p>Press <b>Claim</b> – points land instantly. Each code works once.</p></div>
                <div class="step-pill"><span class="n">4</span><p>Swap points for rewards and show the code to collect.</p></div>
                <a href="scan.php" class="btn btn-primary w-100 mt-2">📷 Scan now</a>
            </div>
        </div>
    </div>

</div>

</body>
</html>
