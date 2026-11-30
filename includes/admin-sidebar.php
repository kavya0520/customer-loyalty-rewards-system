<?php
/**
 * Reusable admin sidebar.
 *
 * Include this file inside <div class="admin-layout"> on every admin page.
 * The active link is detected automatically from the current script name,
 * so pages do not need to pass any variable.
 */

$adminCurrentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');

// Pages that belong to a parent menu item (e.g. add/edit product -> Products).
$adminPageAliases = [
    'add-product.php'  => 'products.php',
    'edit-product.php' => 'products.php',
];
$adminCurrentPage = $adminPageAliases[$adminCurrentPage] ?? $adminCurrentPage;

$adminMenu = [
    'MAIN MENU' => [
        ['dashboard.php',     '▦', 'Dashboard'],
        ['products.php',      '▣', 'Products'],
        ['qr-management.php', '▤', 'QR Management'],
        ['customers.php',     '♙', 'Customers'],
        ['rewards.php',       '♛', 'Rewards'],
        ['redemptions.php',   '◇', 'Redemptions'],
        ['transactions.php',  '⇄', 'Transactions'],
        ['scan-logs.php',     '◷', 'Scan Logs'],
    ],
    'SYSTEM' => [
        ['reports.php',       '▧', 'Reports'],
    ],
];
?>
<button type="button" class="admin-menu-toggle" id="adminMenuToggle"
        aria-controls="adminSidebar" aria-expanded="false"
        aria-label="Toggle navigation menu">
    ☰ <span>Menu</span>
</button>
<div class="admin-sidebar-backdrop" id="adminSidebarBackdrop"></div>

<aside class="admin-sidebar" id="adminSidebar">

    <div class="admin-brand">
        <span class="admin-brand-icon">🎁</span>
        <span>KIDDOREWARDS</span>
    </div>

    <?php foreach ($adminMenu as $heading => $links): ?>

        <div class="sidebar-heading"><?= escape($heading) ?></div>

        <?php foreach ($links as [$href, $icon, $label]): ?>
            <a href="<?= escape($href) ?>"
               class="sidebar-link<?= $adminCurrentPage === $href ? ' active' : '' ?>"
               <?= $adminCurrentPage === $href ? 'aria-current="page"' : '' ?>>
                <span><?= $icon ?></span> <?= escape($label) ?>
            </a>
        <?php endforeach; ?>

    <?php endforeach; ?>

    <form method="POST" action="../logout.php">
        <input type="hidden" name="csrf_token"
               value="<?= escape(csrf_token()) ?>">

        <button type="submit" class="sidebar-link sidebar-logout">
            <span>↪</span> Logout
        </button>
    </form>

</aside>
