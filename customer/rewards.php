<?php

require_once '../config/bootstrap.php';

requireCustomer();

$userId = (int) $_SESSION['user']['id'];

/* Handle reward redemption */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $rewardId = filter_input(INPUT_POST, 'reward_id', FILTER_VALIDATE_INT);

    if (!$rewardId || $rewardId < 1) {
        $_SESSION['reward_message'] = [
            'type' => 'danger',
            'text' => 'Invalid reward selected.'
        ];

        header('Location: rewards.php');
        exit;
    }

    try {

        $pdo->beginTransaction();

        // Lock customer account.
        $stmt = $pdo->prepare(
            "SELECT points_balance
             FROM users
             WHERE id = ? AND role = 'customer' AND is_active = 1
             FOR UPDATE"
        );

        $stmt->execute([$userId]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            throw new Exception('Customer account not found.');
        }

        // Lock reward record.
        $stmt = $pdo->prepare(
            "SELECT id, name, points_required, stock
             FROM rewards
             WHERE id = ? AND is_active = 1
             FOR UPDATE"
        );

        $stmt->execute([$rewardId]);
        $reward = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$reward) {
            throw new Exception('This reward is unavailable.');
        }

        $requiredPoints = (int) $reward['points_required'];
        $availablePoints = (int) $customer['points_balance'];
        $stock = (int) $reward['stock'];

        if ($stock <= 0) {
            throw new Exception('Sorry, this reward is out of stock.');
        }

        if ($requiredPoints <= 0) {
            throw new Exception('This reward has an invalid points value.');
        }

        if ($availablePoints < $requiredPoints) {
            throw new Exception('You do not have enough points for this reward.');
        }

        // Deduct customer points.
        $stmt = $pdo->prepare(
            "UPDATE users
             SET points_balance = points_balance - ?
             WHERE id = ?"
        );

        $stmt->execute([$requiredPoints, $userId]);

        // Reduce reward stock.
        $stmt = $pdo->prepare(
            "UPDATE rewards
             SET stock = stock - 1
             WHERE id = ? AND stock > 0"
        );

        $stmt->execute([$rewardId]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception('Reward stock is no longer available.');
        }

        // Generate unique redemption code.
        $redemptionCode = 'KIDDO-' . strtoupper(bin2hex(random_bytes(6)));

        // Save redemption.
        $stmt = $pdo->prepare(
            "INSERT INTO redemptions
             (user_id, reward_id, points_used, redemption_code, status)
             VALUES (?, ?, ?, ?, 'pending')"
        );

        $stmt->execute([
            $userId,
            $rewardId,
            $requiredPoints,
            $redemptionCode
        ]);

        // Record points transaction.
        $description = 'Redeemed reward: ' . $reward['name'];

        $stmt = $pdo->prepare(
            "INSERT INTO point_transactions
             (user_id, type, points, description)
             VALUES (?, 'redeemed', ?, ?)"
        );

        $stmt->execute([
            $userId,
            $requiredPoints,
            $description
        ]);

        $pdo->commit();

        $_SESSION['reward_message'] = [
            'type' => 'success',
            'text' => 'Congratulations! You redeemed '
                    . $reward['name']
                    . '. Your redemption code is '
                    . $redemptionCode
                    . '.'
        ];

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $_SESSION['reward_message'] = [
            'type' => 'danger',
            'text' => $e instanceof PDOException
                ? 'Something went wrong. Please try again.'
                : $e->getMessage()
        ];
    }

    header('Location: rewards.php');
    exit;
}


/* Fetch customer information */
$stmt = $pdo->prepare(
    "SELECT name, points_balance
     FROM users
     WHERE id = ? AND is_active = 1"
);

$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}


/* Fetch available rewards */
$stmt = $pdo->query(
    "SELECT id, name, description, points_required, stock, image
     FROM rewards
     WHERE is_active = 1
     ORDER BY points_required ASC"
);

$rewards = $stmt->fetchAll(PDO::FETCH_ASSOC);


/* Get flash message */
$message = $_SESSION['reward_message'] ?? null;
unset($_SESSION['reward_message']);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Rewards - KiddoRewards</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link rel="stylesheet" href="../assets/css/style.css">


</head>

<body<?= ($message && $message['type'] === 'success') ? ' data-celebrate' : '' ?>>

<?php require_once '../includes/customer-navbar.php'; ?>


<div class="container py-4 py-md-5" style="max-width: 1080px;">

    <div class="points-card mb-4 reveal">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
            <div>
                <h5 class="mb-1">Hi <?= escape(explode(' ', trim($user['name']))[0]) ?>, you have</h5>
                <h1 class="fw-bold mb-0" style="font-size:64px;line-height:1;">
                    <span data-count="<?= (int)$user['points_balance'] ?>"><?= number_format((int)$user['points_balance']) ?></span>
                    <small class="fs-5">points</small>
                </h1>
                <p class="mb-0 mt-2">Pick a reward you love 👇</p>
            </div>
            <a href="scan.php" class="btn btn-light btn-lg">📷 Scan for more points</a>
        </div>
    </div>

    <?php if ($message): ?>

        <div class="alert alert-<?= escape($message['type']) ?> alert-dismissible fade show">

            <?= escape($message['text']) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
            ></button>

        </div>

    <?php endif; ?>


    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>
            <h3 class="fw-bold mb-1">Reward shop 🛍️</h3>
            <p class="text-muted mb-0">
                Redeem your points for exciting gifts.
            </p>
        </div>

        <a href="points-history.php" class="btn btn-outline-primary">
            Points History
        </a>

    </div>


    <div class="row g-4">

        <?php if (empty($rewards)): ?>

            <div class="col-12">

                <div class="card p-5 text-center">

                    <h4>No rewards available yet</h4>

                    <p class="text-muted mb-0">
                        Please check back later!
                    </p>

                </div>

            </div>

        <?php else: ?>

            <?php foreach ($rewards as $reward): ?>

                <?php
                    $enoughPoints =
                        (int)$user['points_balance'] >=
                        (int)$reward['points_required'];

                    $inStock = (int)$reward['stock'] > 0;
                ?>

                <div class="col-md-6 col-lg-4">

                    <div class="reward-card h-100 reveal" data-tilt>

                        <?php if ($enoughPoints && $inStock): ?><span class="ready-tag">Ready to redeem!</span><?php endif; ?>

                        <div class="reward-image">

                            <?php if (!empty($reward['image'])): ?>

                                <img
                                    src="<?= escape(imageSrc($reward['image'])) ?>"
                                    alt="<?= escape($reward['name']) ?>"
                                >

                            <?php else: ?>

                                <div class="reward-placeholder">🎁</div>

                            <?php endif; ?>

                        </div>


                        <div class="card-body">

                            <h5 class="fw-bold">
                                <?= escape($reward['name']) ?>
                            </h5>

                            <p class="text-muted small">
                                <?= escape($reward['description'] ?? '') ?>
                            </p>

                            <div class="mb-3">

                                <span class="reward-points">
                                    ⭐ <?= number_format((int)$reward['points_required']) ?> points
                                </span>

                            </div>

                            <?php if (!$enoughPoints && $inStock):
                                $need = (int)$reward['points_required'] - (int)$user['points_balance'];
                                $pct = min(100, (int)floor((int)$user['points_balance'] / max(1, (int)$reward['points_required']) * 100)); ?>
                                <div class="small fw-bold mb-1"><?= number_format($need) ?> more points to go</div>
                                <div class="afford-bar"><i data-width="<?= $pct ?>" style="width: <?= $pct ?>%"></i></div>
                            <?php endif; ?>

                            <p class="small text-muted mt-2">
                                <?php if ($inStock): ?>
                                    <?= (int)$reward['stock'] ?> available
                                <?php else: ?>
                                    Out of stock
                                <?php endif; ?>
                            </p>


                            <form method="POST" action="rewards.php"
                                  data-confirm="<?= escape('Spend ' . number_format((int)$reward['points_required']) . ' points on ' . $reward['name'] . '? Points are deducted right away.') ?>"
                                  data-confirm-title="Redeem this reward?" data-confirm-icon="🎁">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= escape(csrf_token()) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="reward_id"
                                    value="<?= (int)$reward['id'] ?>"
                                >

                                <button
                                    type="submit"
                                    class="btn redeem-btn w-100"
                                    <?= (!$enoughPoints || !$inStock) ? 'disabled' : '' ?>
                                >

                                    <?php if (!$inStock): ?>
                                        Out of Stock
                                    <?php elseif (!$enoughPoints): ?>
                                        Not Enough Points
                                    <?php else: ?>
                                        Redeem Now
                                    <?php endif; ?>

                                </button>

                            </form>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>

    </div>

</div>

</body>
</html>
