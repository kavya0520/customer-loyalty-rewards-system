<?php

require_once '../config/bootstrap.php';
requireAdmin();

require_once '../vendor/autoload.php';

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\RoundBlockSizeMode;

$message = '';
$error = '';

// Base URL placed inside every QR code. Set APP_URL in .env (for example your
// LAN IP while testing on a phone, or your HTTPS domain when hosted).
$baseUrl = appBaseUrl();

$uploadFolder = dirname(__DIR__) . '/uploads/qr-codes/';

// Fetch active products.
$products = $pdo->query(
    "SELECT id, name, points_per_product
     FROM products
     WHERE is_active = 1
     ORDER BY name"
)->fetchAll();

/**
 * Delete QR codes by id.
 *
 * - The QR row is removed, so the printed code can never be scanned again
 *   (a scan shows "invalid QR code").
 * - Points already awarded to customers are NOT taken back; the ledger rows
 *   simply stop pointing at the deleted code (qr_code_id becomes NULL).
 * - The stored PNG image is removed from disk.
 *
 * Returns the number of deleted codes.
 */
function deleteQrCodes(PDO $pdo, array $ids, string $uploadFolder): int
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));

    if (!$ids) {
        return 0;
    }

    $deleted = 0;

    // Work in chunks so the IN (...) list stays small.
    foreach (array_chunk($ids, 200) as $chunk) {
        $marks = implode(',', array_fill(0, count($chunk), '?'));

        $pdo->beginTransaction();

        try {
            $pdo->prepare("UPDATE point_transactions SET qr_code_id = NULL WHERE qr_code_id IN ($marks)")->execute($chunk);
            $pdo->prepare("UPDATE scan_logs SET qr_code_id = NULL WHERE qr_code_id IN ($marks)")->execute($chunk);

            $del = $pdo->prepare("DELETE FROM qr_codes WHERE id IN ($marks)");
            $del->execute($chunk);
            $deleted += $del->rowCount();

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        // Remove the image files only after the database delete succeeded.
        foreach ($chunk as $id) {
            $file = $uploadFolder . $id . '.png';
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    return $deleted;
}

$action = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['action'] ?? 'generate') : '';

// Delete selected / all-unused QR codes.
if ($action === 'delete' || $action === 'delete_unused') {

    verify_csrf_token();

    try {
        if ($action === 'delete') {

            $ids = $_POST['ids'] ?? [];
            if (!is_array($ids) || count($ids) === 0) {
                throw new Exception('Select at least one QR code to delete.');
            }
            if (count($ids) > 500) {
                throw new Exception('You can delete up to 500 QR codes at a time.');
            }

            $count = deleteQrCodes($pdo, $ids, $uploadFolder);
            setFlash('success', $count . ' QR code' . ($count === 1 ? '' : 's') . ' deleted.');

        } else {

            // Delete every UNUSED code (optionally only one batch).
            $batch = trim((string)($_POST['batch_filter'] ?? ''));

            if ($batch !== '') {
                $stmt = $pdo->prepare("SELECT id FROM qr_codes WHERE status = 'unused' AND batch_number = ?");
                $stmt->execute([$batch]);
            } else {
                $stmt = $pdo->query("SELECT id FROM qr_codes WHERE status = 'unused'");
            }

            $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $count = deleteQrCodes($pdo, $ids, $uploadFolder);
            setFlash('success', $count . ' unused QR code' . ($count === 1 ? '' : 's')
                . ($batch !== '' ? ' from batch "' . $batch . '"' : '') . ' deleted.');
        }

    } catch (Throwable $e) {
        error_log('QR delete error: ' . $e->getMessage());
        setFlash('danger', $e instanceof PDOException ? 'Database error while deleting. Nothing was changed.' : $e->getMessage());
    }

    header('Location: qr-management.php');
    exit;
}

// Generate QR codes.
if ($action === 'generate') {

    verify_csrf_token();

    try {

        $productId = (int)($_POST['product_id'] ?? 0);
        $quantity = filter_var(
            $_POST['quantity'] ?? null,
            FILTER_VALIDATE_INT
        );

        $batchNumber = trim($_POST['batch_number'] ?? '');

        if ($quantity === false || $quantity < 1 || $quantity > 100) {
            throw new Exception('Enter a quantity between 1 and 100.');
        }

        if (strlen($batchNumber) > 100) {
            throw new Exception('Batch number must not exceed 100 characters.');
        }

        $stmt = $pdo->prepare(
            "SELECT id, name, points_per_product
             FROM products
             WHERE id = ? AND is_active = 1"
        );

        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            throw new Exception('Please select a valid active product.');
        }

        if (!is_dir($uploadFolder)) {
            if (!mkdir($uploadFolder, 0755, true)) {
                throw new Exception('Unable to create QR image folder.');
            }
        }

        if (!is_writable($uploadFolder)) {
            throw new Exception('QR image folder is not writable.');
        }

        $createdFiles = [];

        try {

            $pdo->beginTransaction();

            $insert = $pdo->prepare(
                "INSERT INTO qr_codes
                 (token_hash, product_id, batch_number, status)
                 VALUES (?, ?, ?, 'unused')"
            );

            for ($i = 0; $i < $quantity; $i++) {

                // Generate a unique secret token.
                $token = bin2hex(random_bytes(32));

                // Store only the SHA-256 hash in the database.
                $tokenHash = hash('sha256', $token);

                $insert->execute([
                    $tokenHash,
                    $productId,
                    $batchNumber !== '' ? $batchNumber : null
                ]);

                $qrId = (int)$pdo->lastInsertId();

                // QR code contains the scanning URL.
                $scanUrl = $baseUrl . '/scan.php?token=' .
                    rawurlencode($token);

                $qr = Builder::create()
                    ->writer(new PngWriter())
                    ->data($scanUrl)
                    ->encoding(new Encoding('UTF-8'))
                    ->errorCorrectionLevel(ErrorCorrectionLevel::High)
                    ->size(320)
                    ->margin(10)
                    ->roundBlockSizeMode(RoundBlockSizeMode::Margin)
                    ->build();

                $imagePath = $uploadFolder . $qrId . '.png';

                if (file_put_contents($imagePath, $qr->getString()) === false) {
                    throw new Exception('Unable to save a QR image.');
                }

                $createdFiles[] = $imagePath;
            }

            $pdo->commit();

            $message = $quantity .
                ' QR codes generated successfully for ' .
                $product['name'] . '!';

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            foreach ($createdFiles as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            throw $e;
        }

    } catch (PDOException $e) {

        error_log('QR generation database error: ' . $e->getMessage());

        $error = 'Database error. Please check your QR table and try again.';

    } catch (Throwable $e) {

        error_log('QR generation error: ' . $e->getMessage());

        $error = $e->getMessage();
    }
}

// Statistics.
$totalQr = (int)$pdo->query(
    "SELECT COUNT(*) FROM qr_codes"
)->fetchColumn();

$unusedQr = (int)$pdo->query(
    "SELECT COUNT(*) FROM qr_codes WHERE status = 'unused'"
)->fetchColumn();

$redeemedQr = (int)$pdo->query(
    "SELECT COUNT(*) FROM qr_codes WHERE status = 'redeemed'"
)->fetchColumn();

// Filters for the list.
$filterStatus = getString('status', 10);
if (!in_array($filterStatus, ['unused', 'redeemed'], true)) {
    $filterStatus = '';
}
$filterBatch = getString('batch', 100);

$where = [];
$params = [];
if ($filterStatus !== '') {
    $where[] = 'q.status = ?';
    $params[] = $filterStatus;
}
if ($filterBatch !== '') {
    $where[] = 'q.batch_number = ?';
    $params[] = $filterBatch;
}

$stmt = $pdo->prepare(
    "SELECT q.id, q.batch_number, q.status,
            q.created_at, q.redeemed_at,
            p.name AS product_name,
            p.points_per_product
     FROM qr_codes q
     INNER JOIN products p ON p.id = q.product_id"
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . " ORDER BY q.id DESC
     LIMIT 200"
);
$stmt->execute($params);
$qrCodes = $stmt->fetchAll();

$batches = $pdo->query(
    "SELECT DISTINCT batch_number FROM qr_codes
     WHERE batch_number IS NOT NULL AND batch_number <> ''
     ORDER BY batch_number"
)->fetchAll(PDO::FETCH_COLUMN);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>QR Management | KiddoRewards</title>

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

    <link rel="stylesheet" href="../assets/css/admin.css">

    <style>
        .qr-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .qr-heading h3 {
            font-size: 22px;
            font-weight: 700;
        }

        .qr-heading p {
            color: #9092a4;
            font-size: 13px;
        }

        .qr-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
        }

        .qr-stat,
        .qr-form-card,
        .qr-table-card {
            background: white;
            border: 1px solid #eeeef3;
            border-radius: 15px;
            padding: 22px;
            box-shadow: 0 5px 18px rgba(40,35,80,0.035);
        }

        .qr-stat span {
            color: #85879a;
            font-size: 12px;
        }

        .qr-stat h2 {
            font-size: 27px;
            font-weight: 800;
            margin-top: 9px;
        }

        .qr-form-card {
            margin-bottom: 25px;
        }

        .qr-form-card h4,
        .qr-table-card h4 {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 20px;
        }

        .qr-generate-btn {
            background: #ff5a36;
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 9px;
            font-weight: 600;
        }

        .qr-generate-btn:hover {
            background: #e0401d;
            color: white;
        }

        .qr-image {
            width: 85px;
            height: 85px;
            object-fit: contain;
            border: 1px solid #eee;
            border-radius: 8px;
            padding: 4px;
        }

        .qr-status {
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }

        .qr-unused {
            background: #e8f8f0;
            color: #249667;
        }

        .qr-redeemed {
            background: #ffe9a6;
            color: #ff5a36;
        }

        .qr-table-card {
            overflow: hidden;
        }


        .qr-bulkbar {
            display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
            background: #f5f2ff; border: 1px dashed #cdbff5; border-radius: 12px; padding: 10px 14px; margin-bottom: 14px;
            transition: background .25s, border-color .25s;
        }
        .qr-bulkbar.active { background: #fff1f1; border-color: #f2a5a5; }
        .qr-zoom { cursor: zoom-in; transition: transform .2s; }
        .qr-zoom:hover { transform: scale(1.12); }
        .qr-modal { border: 0; border-radius: 22px; box-shadow: 0 30px 70px rgba(40, 20, 120, .3); }
        .qr-big { width: 100%; max-width: 300px; border: 1px solid #eee; border-radius: 16px; padding: 8px; background: #fff; }

        @media(max-width: 700px) {
            .qr-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>

</head>

<body>

<div class="admin-layout">

    <!-- SIDEBAR -->

    <?php require_once '../includes/admin-sidebar.php'; ?>

    <!-- MAIN CONTENT -->

    <main class="admin-main">

        <header class="admin-topbar">

            <div>
                <h4>QR Management</h4>
                <p>Generate and manage product QR codes.</p>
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

            <div class="qr-heading">
                <div>
                    <h3>QR Code Management</h3>
                    <p>Generate unique QR codes for your toy products.</p>
                </div>
            </div>

            <?= renderFlash() ?>

            <?php if ($message): ?>
                <div class="alert alert-success">
                    <?= escape($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="alert alert-danger">
                    <?= escape($error) ?>
                </div>
            <?php endif; ?>

            <!-- STATISTICS -->

            <div class="qr-stats">

                <div class="qr-stat">
                    <span>Total QR Codes</span>
                    <h2><?= number_format($totalQr) ?></h2>
                </div>

                <div class="qr-stat">
                    <span>Unused QR Codes</span>
                    <h2><?= number_format($unusedQr) ?></h2>
                </div>

                <div class="qr-stat">
                    <span>Redeemed QR Codes</span>
                    <h2><?= number_format($redeemedQr) ?></h2>
                </div>

            </div>

            <!-- GENERATE FORM -->

            <div class="qr-form-card">

                <h4>＋ Generate New QR Codes</h4>

                <form method="POST">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="generate">

                    <div class="row g-3">

                        <div class="col-md-6">

                            <label class="form-label">Select Product</label>

                            <select name="product_id"
                                    class="form-select"
                                    required>

                                <option value="">Choose Product</option>

                                <?php foreach ($products as $product): ?>

                                    <option value="<?= (int)$product['id'] ?>">
                                        <?= escape($product['name']) ?>
                                        (<?= (int)$product['points_per_product'] ?> points)
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">Batch Number</label>

                            <input type="text"
                                   name="batch_number"
                                   class="form-control"
                                   maxlength="100"
                                   placeholder="Example: BATCH-001">

                        </div>

                        <div class="col-md-6">

                            <label class="form-label">Number of QR Codes</label>

                            <input type="number"
                                   name="quantity"
                                   class="form-control"
                                   min="1"
                                   max="100"
                                   value="100"
                                   required>

                            <small class="text-muted">
                                You can generate up to 100 codes at once.
                            </small>

                        </div>

                        <div class="col-12">

                            <button type="submit"
                                    class="btn qr-generate-btn"
                                    <?= count($products) === 0 ? 'disabled' : '' ?>
                                    onclick="return confirm('Generate these QR codes?')">

                                Generate QR Codes

                            </button>

                        </div>

                    </div>

                </form>

            </div>

            <!-- QR CODE TABLE -->

            <div class="qr-table-card">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <h4 class="mb-0">Generated QR Codes</h4>

                    <!-- Filters -->
                    <form method="GET" class="d-flex gap-2 flex-wrap">
                        <select name="status" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                            <option value="">All statuses</option>
                            <option value="unused" <?= $filterStatus === 'unused' ? 'selected' : '' ?>>Unused</option>
                            <option value="redeemed" <?= $filterStatus === 'redeemed' ? 'selected' : '' ?>>Redeemed</option>
                        </select>
                        <select name="batch" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                            <option value="">All batches</option>
                            <?php foreach ($batches as $b): ?>
                                <option value="<?= escape($b) ?>" <?= $filterBatch === $b ? 'selected' : '' ?>><?= escape($b) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($filterStatus !== '' || $filterBatch !== ''): ?>
                            <a href="qr-management.php" class="btn btn-sm btn-outline-secondary">Clear</a>
                        <?php endif; ?>
                    </form>
                </div>

                <!-- Bulk delete bar -->
                <form method="POST" id="bulkForm">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete" id="bulkAction">
                    <input type="hidden" name="batch_filter" value="<?= escape($filterBatch) ?>">

                    <div class="qr-bulkbar" id="bulkBar">
                        <span><strong id="selCount">0</strong> selected</span>
                        <div class="d-flex gap-2 flex-wrap">
                            <button type="button" class="btn btn-sm btn-danger" id="deleteSelectedBtn" disabled>
                                🗑 Delete selected
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="deleteUnusedBtn"
                                    <?= $unusedQr === 0 ? 'disabled' : '' ?>>
                                Delete all unused<?= $filterBatch !== '' ? ' in this batch' : '' ?>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">

                        <table class="table table-hover align-middle">

                            <thead>
                                <tr>
                                    <th style="width:34px">
                                        <input type="checkbox" class="form-check-input" id="selectAll" aria-label="Select all">
                                    </th>
                                    <th>QR ID</th>
                                    <th>QR Image</th>
                                    <th>Product</th>
                                    <th>Batch</th>
                                    <th>Points</th>
                                    <th>Status</th>
                                    <th>Created</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>

                            <tbody>

                            <?php if (!$qrCodes): ?>

                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">
                                        No QR codes found.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($qrCodes as $qr):
                                    $imageRelative = 'qr-image.php?id=' . (int)$qr['id'];
                                    $imageAbsolute = $uploadFolder . (int)$qr['id'] . '.png';
                                    $hasImage = is_file($imageAbsolute);
                                    $isRedeemed = $qr['status'] === 'redeemed';
                                ?>

                                    <tr>
                                        <td>
                                            <input type="checkbox" class="form-check-input row-check" name="ids[]"
                                                   value="<?= (int)$qr['id'] ?>"
                                                   data-redeemed="<?= $isRedeemed ? '1' : '0' ?>"
                                                   aria-label="Select QR #<?= (int)$qr['id'] ?>">
                                        </td>

                                        <td>#<?= (int)$qr['id'] ?></td>

                                        <td>
                                            <?php if ($hasImage): ?>
                                                <img src="<?= escape($imageRelative) ?>" class="qr-image qr-zoom"
                                                     alt="QR Code #<?= (int)$qr['id'] ?>"
                                                     data-id="<?= (int)$qr['id'] ?>"
                                                     data-product="<?= escape($qr['product_name']) ?>"
                                                     data-points="<?= (int)$qr['points_per_product'] ?>"
                                                     title="Click to enlarge">
                                            <?php else: ?>
                                                <span class="text-muted">Image missing</span>
                                            <?php endif; ?>
                                        </td>

                                        <td><?= escape($qr['product_name']) ?></td>
                                        <td><?= escape($qr['batch_number'] ?? '-') ?></td>
                                        <td><?= (int)$qr['points_per_product'] ?></td>

                                        <td>
                                            <span class="qr-status <?= $isRedeemed ? 'qr-redeemed' : 'qr-unused' ?>">
                                                <?= escape(ucfirst($qr['status'])) ?>
                                            </span>
                                        </td>

                                        <td><?= escape($qr['created_at']) ?></td>

                                        <td class="text-end text-nowrap">
                                            <?php if ($hasImage): ?>
                                                <button type="button" class="btn btn-sm btn-outline-primary qr-zoom-btn"
                                                        data-id="<?= (int)$qr['id'] ?>"
                                                        data-product="<?= escape($qr['product_name']) ?>"
                                                        data-points="<?= (int)$qr['points_per_product'] ?>">View</button>
                                                <a href="<?= escape($imageRelative) ?>"
                                                   download="QR-<?= (int)$qr['id'] ?>.png"
                                                   class="btn btn-sm btn-outline-secondary">Download</a>
                                            <?php endif; ?>
                                            <button type="button" class="btn btn-sm btn-outline-danger row-delete"
                                                    data-id="<?= (int)$qr['id'] ?>"
                                                    data-redeemed="<?= $isRedeemed ? '1' : '0' ?>">Delete</button>
                                        </td>
                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                            </tbody>

                        </table>

                    </div>
                </form>

                <small class="text-muted">
                    Showing the latest 200 QR codes<?= ($filterStatus !== '' || $filterBatch !== '') ? ' matching your filter' : '' ?>.
                </small>

            </div>

        </section>

    </main>

</div>

<!-- Enlarged QR (scan it straight from this screen or print it) -->
<div class="modal fade" id="qrViewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content qr-modal">
            <div class="modal-body text-center p-4">
                <button type="button" class="btn-close float-end" data-bs-dismiss="modal" aria-label="Close"></button>
                <h5 class="mb-1" id="qrViewTitle">QR</h5>
                <p class="text-muted small mb-3" id="qrViewSub"></p>
                <img id="qrViewImg" alt="QR code" class="qr-big">
                <p class="small text-muted mt-3 mb-3">Scan this with a phone camera to test the sign-in &amp; claim flow.</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-outline-primary btn-sm" id="qrPrintBtn">🖨 Print</button>
                    <a id="qrDownloadBtn" class="btn btn-primary btn-sm" download>Download</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Delete confirmation -->
<div class="modal fade" id="qrDeleteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content qr-modal">
            <div class="modal-body p-4">
                <div class="text-center" style="font-size:46px;">🗑️</div>
                <h5 class="text-center mt-1" id="delTitle">Delete QR codes?</h5>
                <p class="text-center text-muted mb-2" id="delText"></p>
                <div class="alert alert-warning small mb-3 d-none" id="delRedeemedWarn">
                    Some selected codes are <strong>already redeemed</strong>. Customers keep the points they earned,
                    but the codes will disappear from this list.
                </div>
                <p class="small text-muted text-center">Deleted codes can no longer be scanned. This cannot be undone.</p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="delConfirm">Yes, delete</button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/admin.js"></script>
<script>
(function () {
    'use strict';

    var form        = document.getElementById('bulkForm');
    var action      = document.getElementById('bulkAction');
    var selectAll   = document.getElementById('selectAll');
    var checks      = Array.prototype.slice.call(document.querySelectorAll('.row-check'));
    var selCount    = document.getElementById('selCount');
    var delSelBtn   = document.getElementById('deleteSelectedBtn');
    var delUnusedBtn= document.getElementById('deleteUnusedBtn');
    var bulkBar     = document.getElementById('bulkBar');

    var viewModal   = new bootstrap.Modal(document.getElementById('qrViewModal'));
    var delModal    = new bootstrap.Modal(document.getElementById('qrDeleteModal'));
    var pendingMode = null;

    function checked() { return checks.filter(function (c) { return c.checked; }); }

    function refresh() {
        var n = checked().length;
        selCount.textContent = n;
        delSelBtn.disabled = n === 0;
        bulkBar.classList.toggle('active', n > 0);
        if (selectAll) selectAll.checked = n > 0 && n === checks.length;
    }

    if (selectAll) selectAll.addEventListener('change', function () {
        checks.forEach(function (c) { c.checked = selectAll.checked; });
        refresh();
    });
    checks.forEach(function (c) { c.addEventListener('change', refresh); });
    refresh();

    // ----- delete flow -----
    function askDelete(mode, text, hasRedeemed) {
        pendingMode = mode;
        document.getElementById('delText').textContent = text;
        document.getElementById('delRedeemedWarn').classList.toggle('d-none', !hasRedeemed);
        delModal.show();
    }

    delSelBtn.addEventListener('click', function () {
        var sel = checked();
        if (!sel.length) return;
        var red = sel.some(function (c) { return c.getAttribute('data-redeemed') === '1'; });
        askDelete('selected', 'You are about to delete ' + sel.length + ' QR code' + (sel.length === 1 ? '' : 's') + '.', red);
    });

    delUnusedBtn.addEventListener('click', function () {
        askDelete('unused', 'This deletes every code that has not been claimed yet' +
            (form.elements['batch_filter'].value ? ' in the selected batch.' : ' (all batches).'), false);
    });

    Array.prototype.forEach.call(document.querySelectorAll('.row-delete'), function (btn) {
        btn.addEventListener('click', function () {
            checks.forEach(function (c) { c.checked = (c.value === btn.getAttribute('data-id')); });
            refresh();
            askDelete('selected', 'You are about to delete QR #' + btn.getAttribute('data-id') + '.', btn.getAttribute('data-redeemed') === '1');
        });
    });

    document.getElementById('delConfirm').addEventListener('click', function () {
        action.value = pendingMode === 'unused' ? 'delete_unused' : 'delete';
        if (pendingMode === 'unused') checks.forEach(function (c) { c.checked = false; });
        form.submit();
    });

    // ----- enlarge / print -----
    function openView(id, product, points) {
        var src = 'qr-image.php?id=' + encodeURIComponent(id);
        document.getElementById('qrViewTitle').textContent = 'QR #' + id;
        document.getElementById('qrViewSub').textContent = product + ' · ' + points + ' points';
        document.getElementById('qrViewImg').src = src;
        var dl = document.getElementById('qrDownloadBtn');
        dl.href = src; dl.setAttribute('download', 'QR-' + id + '.png');
        viewModal.show();
    }

    Array.prototype.forEach.call(document.querySelectorAll('.qr-zoom, .qr-zoom-btn'), function (el) {
        el.addEventListener('click', function () {
            openView(el.getAttribute('data-id'), el.getAttribute('data-product'), el.getAttribute('data-points'));
        });
    });

    document.getElementById('qrPrintBtn').addEventListener('click', function () {
        var src = document.getElementById('qrViewImg').src;
        var title = document.getElementById('qrViewTitle').textContent;
        var sub = document.getElementById('qrViewSub').textContent;
        var w = window.open('', '_blank', 'width=480,height=640');
        if (!w) return;
        w.document.write('<title>' + title + '</title><body style="font-family:sans-serif;text-align:center;padding:30px">' +
            '<h2>' + title + '</h2><p>' + sub + '</p><img src="' + src + '" style="width:320px"><script>onload=function(){print()}<\/script>');
        w.document.close();
    });
})();
</script>

</body>
</html>
