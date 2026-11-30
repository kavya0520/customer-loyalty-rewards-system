<?php
/**
 * Reusable customer navigation bar.
 *
 * Include this file right after <body> on every customer page.
 * - The active link is detected automatically from the current script name.
 * - It also loads Bootstrap's JavaScript (needed for the mobile menu and
 *   dismissible alerts), so customer pages must NOT load it again.
 */

$navCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');

$navLinks = [
    ['dashboard.php',          '🏠', 'Home'],
    ['rewards.php',            '🎁', 'Rewards'],
    ['points-history.php',     '⭐', 'Points History'],
    ['redemption-history.php', '🧾', 'Redemptions'],
    ['children.php',           '🧒', 'Children'],
    ['profile.php',            '👤', 'Profile'],
];

// Small points badge in the navbar (optional: skipped if the lookup fails).
$navPoints = null;
if (isset($pdo, $_SESSION['user']['id'])) {
    try {
        $navStmt = $pdo->prepare('SELECT points_balance FROM users WHERE id = ?');
        $navStmt->execute([$_SESSION['user']['id']]);
        $navPoints = $navStmt->fetchColumn();
    } catch (Throwable $e) {
        $navPoints = null;
    }
}
?>
<div class="ticker" aria-hidden="true"><div class="ticker-track">
    <?php for ($t = 0; $t < 2; $t++): ?>
        <span>SCAN</span><b>★</b><span>COLLECT</span><b>★</b><span>REDEEM</span><b>★</b><span>WIN TOYS</span><b>★</b>
        <span>SCAN</span><b>★</b><span>COLLECT</span><b>★</b><span>REDEEM</span><b>★</b><span>WIN TOYS</span><b>★</b>
    <?php endfor; ?>
</div></div>
<nav class="navbar navbar-expand-lg customer-navbar px-3 px-lg-4">
    <div class="container-fluid">

        <a class="navbar-brand" href="dashboard.php"><span class="brand-bounce">🎁</span> KiddoRewards</a>

        <div class="d-flex align-items-center gap-2 ms-auto me-2 d-lg-none">
            <?php if ($navPoints !== null && $navPoints !== false): ?>
                <span class="nav-points-chip">⭐ <?= number_format((int)$navPoints) ?></span>
            <?php endif; ?>
        </div>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse" data-bs-target="#customerNavbar"
                aria-controls="customerNavbar" aria-expanded="false"
                aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="customerNavbar">

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">

                <?php foreach ($navLinks as [$href, $icon, $label]): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $navCurrent === $href ? ' active' : '' ?>"
                           href="<?= escape($href) ?>"
                           <?= $navCurrent === $href ? 'aria-current="page"' : '' ?>>
                            <span aria-hidden="true"><?= $icon ?></span> <?= escape($label) ?>
                        </a>
                    </li>
                <?php endforeach; ?>

                <li class="nav-item ms-lg-2 my-2 my-lg-0">
                    <a class="nav-scan-btn" href="scan.php">📷 Scan QR</a>
                </li>

                <?php if ($navPoints !== null && $navPoints !== false): ?>
                    <li class="nav-item ms-lg-2 my-2 my-lg-0 d-none d-lg-block">
                        <span class="nav-points-chip">⭐ <?= number_format((int)$navPoints) ?> pts</span>
                    </li>
                <?php endif; ?>

                <li class="nav-item ms-lg-2">
                    <form method="POST" action="../logout.php">
                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                        <button type="submit" class="btn btn-outline-primary btn-sm">Logout</button>
                    </form>
                </li>

            </ul>
        </div>
    </div>
</nav>

<!-- Mobile bottom bar with the big Scan button in the middle -->
<nav class="bottom-bar" aria-label="Quick navigation">
    <a href="dashboard.php" class="<?= $navCurrent === 'dashboard.php' ? 'active' : '' ?>">
        <span class="bb-ico">🏠</span>Home
    </a>
    <a href="rewards.php" class="<?= $navCurrent === 'rewards.php' ? 'active' : '' ?>">
        <span class="bb-ico">🎁</span>Rewards
    </a>
    <a href="scan.php" class="bb-scan" aria-label="Scan QR code">
        <span class="fab">📷</span><small>Scan</small>
    </a>
    <a href="points-history.php" class="<?= $navCurrent === 'points-history.php' ? 'active' : '' ?>">
        <span class="bb-ico">⭐</span>Points
    </a>
    <a href="profile.php" class="<?= $navCurrent === 'profile.php' ? 'active' : '' ?>">
        <span class="bb-ico">👤</span>Me
    </a>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="../assets/js/kiddo.js" defer></script>
