<?php
/**
 * Shared admin page header: <head>, sidebar and top bar.
 *
 * Set these variables BEFORE including this file:
 *   $pageTitle    (string)  browser tab + top bar heading
 *   $pageSubtitle (string)  optional small text under the heading
 *   $extraHead    (string)  optional extra HTML for <head> (trusted, static only)
 *
 * Close the layout with includes/admin-footer.php.
 */
$pageTitle    = $pageTitle ?? 'Admin';
$pageSubtitle = $pageSubtitle ?? '';
$extraHead    = $extraHead ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= escape($pageTitle) ?> | KiddoRewards Admin</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
    <?= $extraHead ?>
</head>
<body>

<div class="admin-layout">

    <?php require_once __DIR__ . '/admin-sidebar.php'; ?>

    <main class="admin-main">

        <header class="admin-topbar">
            <div>
                <h4><?= escape($pageTitle) ?></h4>
                <?php if ($pageSubtitle !== ''): ?>
                    <p><?= escape($pageSubtitle) ?></p>
                <?php endif; ?>
            </div>

            <div class="admin-profile">
                <div class="admin-avatar">
                    <?= escape(strtoupper(mb_substr($_SESSION['user']['name'] ?? 'A', 0, 1))) ?>
                </div>
                <div>
                    <strong><?= escape($_SESSION['user']['name'] ?? 'Admin') ?></strong>
                    <small>Administrator</small>
                </div>
            </div>
        </header>

        <section class="dashboard-content">
