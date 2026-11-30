<?php

require_once __DIR__ . '/config/bootstrap.php';

// Root-level login protection.
if (empty($_SESSION['user']['id'])) {

    $tokenForLogin = $_GET['token'] ?? '';

    if (
        !is_string($tokenForLogin) ||
        !preg_match('/^[a-f0-9]{64}$/', $tokenForLogin)
    ) {
        http_response_code(400);
        exit('Invalid QR code. Please scan the code inside your toy box.');
    }

    $returnTo = 'scan.php?token=' . rawurlencode($tokenForLogin);

    // After scanning with the phone camera the customer lands on Sign in.
    // login.php has a "Sign up" link for new customers and keeps this
    // return address either way, so they come straight back to claim.
    header('Location: login.php?return=' . rawurlencode($returnTo));
    exit;
}

$userId = (int) $_SESSION['user']['id'];

// Confirm that the logged-in account is an active customer.
$stmt = $pdo->prepare(
    "SELECT id, name, role, is_active
     FROM users
     WHERE id = ?"
);
$stmt->execute([$userId]);
$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer || (int)$customer['is_active'] !== 1) {
    $_SESSION = [];
    session_destroy();
    header('Location: login.php');
    exit;
}

if ($customer['role'] !== 'customer') {
    http_response_code(403);
    exit('Only customer accounts can claim product points.');
}

function recordScan(
    PDO $pdo,
    int $userId,
    ?int $qrCodeId,
    string $status,
    string $message
): void {
    $stmt = $pdo->prepare(
        "INSERT INTO scan_logs
         (user_id, qr_code_id, status, message, ip_address)
         VALUES (?, ?, ?, ?, ?)"
    );

    $stmt->execute([
        $userId,
        $qrCodeId,
        $status,
        $message,
        $_SERVER['REMOTE_ADDR'] ?? null
    ]);
}

$token = '';
$product = null;
$message = '';
$messageType = '';
$claimed = false;
$newBalance = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $token = $_POST['token'] ?? '';

    if (!is_string($token) ||
        !preg_match('/^[a-f0-9]{64}$/', $token)) {

        $message = 'Invalid QR code. Please scan a valid product QR code.';
        $messageType = 'danger';

        recordScan($pdo, $userId, null, 'failed', 'Invalid QR token.');

    } else {

        try {
            $pdo->beginTransaction();

            $tokenHash = hash('sha256', $token);

            // Lock the QR record to prevent simultaneous redemptions.
            $stmt = $pdo->prepare(
                "SELECT
                    q.id AS qr_id,
                    q.status AS qr_status,
                    p.id AS product_id,
                    p.name AS product_name,
                    p.points_per_product,
                    p.is_active
                 FROM qr_codes q
                 INNER JOIN products p ON p.id = q.product_id
                 WHERE q.token_hash = ?
                 FOR UPDATE"
            );

            $stmt->execute([$tokenHash]);
            $qr = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$qr) {

                recordScan(
                    $pdo,
                    $userId,
                    null,
                    'failed',
                    'QR code not found.'
                );

                $pdo->commit();

                $message = 'This QR code is invalid.';
                $messageType = 'danger';

            } elseif ($qr['qr_status'] !== 'unused') {

                recordScan(
                    $pdo,
                    $userId,
                    (int)$qr['qr_id'],
                    'failed',
                    'QR code has already been redeemed.'
                );

                $pdo->commit();

                $message = 'This QR code has already been redeemed. Points cannot be claimed again.';
                $messageType = 'warning';

            } elseif ((int)$qr['is_active'] !== 1) {

                recordScan(
                    $pdo,
                    $userId,
                    (int)$qr['qr_id'],
                    'failed',
                    'Product is inactive.'
                );

                $pdo->commit();

                $message = 'This product is currently unavailable.';
                $messageType = 'danger';

            } elseif ((int)$qr['points_per_product'] <= 0) {

                recordScan(
                    $pdo,
                    $userId,
                    (int)$qr['qr_id'],
                    'failed',
                    'Product has no valid points value.'
                );

                $pdo->commit();

                $message = 'Points cannot be claimed for this product.';
                $messageType = 'danger';

            } else {

                $points = (int)$qr['points_per_product'];
                $qrId = (int)$qr['qr_id'];

                // Mark the QR as redeemed only if it is still unused.
                $updateQr = $pdo->prepare(
                    "UPDATE qr_codes
                     SET status = 'redeemed',
                         redeemed_by = ?,
                         redeemed_at = NOW()
                     WHERE id = ? AND status = 'unused'"
                );

                $updateQr->execute([$userId, $qrId]);

                if ($updateQr->rowCount() !== 1) {
                    throw new RuntimeException('QR redemption conflict.');
                }

                // Add points to the customer's balance.
                $updateUser = $pdo->prepare(
                    "UPDATE users
                     SET points_balance = points_balance + ?
                     WHERE id = ? AND role = 'customer' AND is_active = 1"
                );

                $updateUser->execute([$points, $userId]);

                if ($updateUser->rowCount() !== 1) {
                    throw new RuntimeException('Customer account could not be updated.');
                }

                // Save the points transaction.
                $transaction = $pdo->prepare(
                    "INSERT INTO point_transactions
                     (user_id, type, points, description, qr_code_id)
                     VALUES (?, 'earned', ?, ?, ?)"
                );

                $transaction->execute([
                    $userId,
                    $points,
                    'Points earned for purchasing ' . $qr['product_name'],
                    $qrId
                ]);

                recordScan(
                    $pdo,
                    $userId,
                    $qrId,
                    'success',
                    'Customer successfully claimed product points.'
                );

                $pdo->commit();

                $product = [
                    'name' => $qr['product_name'],
                    'points' => $points
                ];

                $message = 'Congratulations! Your points have been added successfully.';
                $messageType = 'success';
                $claimed = true;

                $balanceStmt = $pdo->prepare('SELECT points_balance FROM users WHERE id = ?');
                $balanceStmt->execute([$userId]);
                $newBalance = (int)$balanceStmt->fetchColumn();
            }

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log('QR redemption error: ' . $e->getMessage());

            $message = 'Something went wrong. Please try again.';
            $messageType = 'danger';
        }
    }

} else {

    // GET only displays product information. It does not redeem the QR.
    $token = $_GET['token'] ?? '';

    if (is_string($token) &&
        preg_match('/^[a-f0-9]{64}$/', $token)) {

        $tokenHash = hash('sha256', $token);

        $stmt = $pdo->prepare(
            "SELECT
                q.status AS qr_status,
                p.name AS product_name,
                p.points_per_product,
                p.is_active
             FROM qr_codes q
             INNER JOIN products p ON p.id = q.product_id
             WHERE q.token_hash = ?"
        );

        $stmt->execute([$tokenHash]);
        $qr = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$qr) {
            $message = 'Invalid QR code.';
            $messageType = 'danger';

        } elseif ($qr['qr_status'] !== 'unused') {
            $message = 'This QR code has already been redeemed.';
            $messageType = 'warning';

        } elseif ((int)$qr['is_active'] !== 1) {
            $message = 'This product is currently unavailable.';
            $messageType = 'danger';

        } elseif ((int)$qr['points_per_product'] <= 0) {
            $message = 'Points cannot be claimed for this product.';
            $messageType = 'danger';

        } else {
            $product = [
                'name' => $qr['product_name'],
                'points' => (int)$qr['points_per_product']
            ];
        }

    } else {
        $message = 'Please scan a valid product QR code.';
        $messageType = 'danger';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#ffc933">

    <title>Claim Reward Points | KiddoRewards</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        body { padding-bottom: 30px; display: flex; align-items: center; min-height: 100vh; }

        .claim-card {
            max-width: 460px; margin: 30px auto; padding: 36px 28px 30px; background: #fff; border: 4px solid var(--ink); border-radius: 30px;
            box-shadow: 10px 10px 0 var(--ink); text-align: center; position: relative; animation: pop .45s cubic-bezier(.2,1.4,.4,1);
        }
        .claim-card::before {
            content: "YOU WIN!"; position: absolute; top: -18px; left: 50%; transform: translateX(-50%) rotate(-3deg);
            background: var(--main); color: #fff; border: 3px solid var(--ink); border-radius: 12px; padding: 2px 18px;
            font-family: 'Lilita One'; letter-spacing: 2px; box-shadow: 3px 3px 0 var(--ink);
        }
        .claim-card.problem::before { content: "OOPS"; background: var(--sun); color: var(--ink); }

        .gift { font-size: 80px; display: inline-block; animation: bob 2.4s ease-in-out infinite; filter: drop-shadow(5px 5px 0 var(--ink)); }
        .gift.open { animation: tada 1s ease both; }
        @keyframes tada { 0% { transform: scale(.3) rotate(-20deg); } 50% { transform: scale(1.3) rotate(8deg); } 100% { transform: scale(1) rotate(0); } }

        .points-big { font-family: 'Lilita One', sans-serif; font-size: 92px; line-height: 1; color: #fff; -webkit-text-stroke: 4px var(--ink); paint-order: stroke fill; text-shadow: 6px 6px 0 var(--ink); }
        .product-pill { display: inline-block; background: var(--sky); color: var(--ink); border: 3px solid var(--ink); font-weight: 800; padding: 5px 16px; border-radius: 999px; box-shadow: 3px 3px 0 var(--ink); }

        .claim-button {
            width: 100%; border: 4px solid var(--ink); color: #fff; font-family: 'Lilita One', sans-serif; font-size: 26px; letter-spacing: 1px; padding: 14px;
            border-radius: 20px; background: var(--main); text-shadow: 0 3px 0 rgba(0,0,0,.3);
            box-shadow: 6px 6px 0 var(--ink); transition: transform .12s, box-shadow .12s;
        }
        .claim-button:hover { transform: translate(-3px, -3px); box-shadow: 9px 9px 0 var(--ink); }
        .claim-button:active { transform: translate(6px, 6px); box-shadow: 0 0 0 var(--ink); }
        .claim-button[disabled] { opacity: .75; }

        .state-icon { font-size: 70px; }
        .balance-chip { display: inline-block; background: var(--sun); border: 3px solid var(--ink); font-weight: 800; padding: 6px 18px; border-radius: 999px; box-shadow: 3px 3px 0 var(--ink); }
    </style>
</head>

<body <?= $claimed ? 'data-celebrate' : '' ?>>

<div class="container">

    <div class="claim-card<?= ($product && !$claimed && $_SERVER['REQUEST_METHOD'] !== 'POST') || ($claimed && $product) ? '' : ' problem' ?>">

        <p class="mb-1 small fw-bold">Hi, <?= escape($customer['name']) ?>! 👋</p>

        <?php if ($product && !$claimed && $_SERVER['REQUEST_METHOD'] !== 'POST'): ?>

            <!-- Ready to claim -->
            <div class="gift">🎁</div>
            <h3 class="mt-2 mb-1">You found a prize!</h3>
            <span class="product-pill"><?= escape($product['name']) ?></span>

            <p class="mt-4 mb-0">This box is worth</p>
            <div class="points-big">+<?= number_format($product['points']) ?></div>
            <p class="fw-bold">reward points</p>

            <form method="POST" id="claimForm">
                <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                <input type="hidden" name="token" value="<?= escape($token) ?>">

                <button type="submit" class="claim-button mt-2" id="claimBtn">✨ Claim my points</button>
            </form>

            <p class="small mt-3 mb-0">Each QR code can be claimed only once.</p>

        <?php elseif ($claimed && $product): ?>

            <!-- Success -->
            <div class="gift open">🎉</div>
            <h3 class="mt-2 mb-1">Points added!</h3>
            <span class="product-pill"><?= escape($product['name']) ?></span>

            <div class="points-big mt-3">+<span data-count="<?= (int)$product['points'] ?>"><?= number_format($product['points']) ?></span></div>
            <p class="fw-bold mb-3">reward points</p>

            <?php if ($newBalance !== null): ?>
                <div class="balance-chip mb-4">⭐ You now have <span data-count="<?= $newBalance ?>"><?= number_format($newBalance) ?></span> points</div>
            <?php endif; ?>

            <div class="d-grid gap-2">
                <a href="customer/rewards.php" class="btn btn-primary btn-lg">🎁 See rewards I can get</a>
                <a href="customer/scan.php" class="btn btn-outline-primary">📷 Scan another code</a>
                <a href="customer/dashboard.php" class="btn btn-light">Go to my home</a>
            </div>

        <?php else: ?>

            <!-- Problem (invalid / already used / unavailable) -->
            <?php
                $icons = ['danger' => '😕', 'warning' => '🙈', 'success' => '🎉', 'info' => 'ℹ️'];
                $icon = $icons[$messageType] ?? '😕';
            ?>
            <div class="state-icon"><?= $icon ?></div>
            <h3 class="mt-2 mb-2"><?= $messageType === 'warning' ? 'Already claimed' : 'Oops!' ?></h3>

            <?php if ($message): ?>
                <div class="alert alert-<?= escape($messageType === 'warning' ? 'warning' : 'danger') ?> mt-3">
                    <?= escape($message) ?>
                </div>
            <?php endif; ?>

            <div class="d-grid gap-2 mt-3">
                <a href="customer/scan.php" class="btn btn-primary">📷 Try another code</a>
                <a href="customer/dashboard.php" class="btn btn-light">Go to my home</a>
            </div>

        <?php endif; ?>

    </div>

</div>

<script src="assets/js/kiddo.js"></script>
<script>
    // Prevent double taps on the claim button while the request is sent.
    (function () {
        var form = document.getElementById('claimForm');
        if (!form) return;
        form.addEventListener('submit', function () {
            var b = document.getElementById('claimBtn');
            b.disabled = true;
            b.textContent = 'Adding points… ✨';
        });
    })();
</script>

</body>
</html>
