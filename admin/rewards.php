<?php

require_once '../config/bootstrap.php';
requireAdmin();

/**
 * Validate and store an uploaded reward image.
 * Returns the relative path to save in the database, or '' when no file was sent.
 * Throws RuntimeException with a user-friendly message on invalid files.
 */
function saveRewardImage(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return '';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please try again.');
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('Image must be 2 MB or smaller.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('Only JPG, PNG or WEBP images are allowed.');
    }

    $folder = dirname(__DIR__) . '/uploads/rewards/';
    if (!is_dir($folder) && !mkdir($folder, 0755, true)) {
        throw new RuntimeException('Could not create the upload folder.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $folder . $filename)) {
        throw new RuntimeException('Could not save the image.');
    }

    return 'uploads/rewards/' . $filename;
}

/** Delete an image only if it lives in our own reward upload folder. */
function deleteRewardImage(?string $path): void
{
    if (!$path || strpos($path, 'uploads/rewards/') !== 0) {
        return;
    }
    $base = realpath(dirname(__DIR__) . '/uploads/rewards');
    $file = realpath(dirname(__DIR__) . '/' . $path);
    if ($base !== false && $file !== false
        && strpos($file, $base . DIRECTORY_SEPARATOR) === 0 && is_file($file)) {
        unlink($file);
    }
}

/* ------------------------------------------------------------------
 * POST actions
 * ------------------------------------------------------------------ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $action = $_POST['action'] ?? '';
    $rewardId = filter_input(INPUT_POST, 'reward_id', FILTER_VALIDATE_INT);

    try {

        if ($action === 'save') {

            $name = trim((string)($_POST['name'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $points = filter_input(INPUT_POST, 'points_required', FILTER_VALIDATE_INT);
            $stock = filter_input(INPUT_POST, 'stock', FILTER_VALIDATE_INT);
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($name === '' || mb_strlen($name) > 150) {
                throw new RuntimeException('Reward name is required (max 150 characters).');
            }
            if (mb_strlen($description) > 1000) {
                throw new RuntimeException('Description must be 1000 characters or fewer.');
            }
            if ($points === false || $points === null || $points < 1 || $points > 1000000) {
                throw new RuntimeException('Points required must be a whole number of at least 1.');
            }
            if ($stock === false || $stock === null || $stock < 0 || $stock > 100000) {
                throw new RuntimeException('Stock must be a whole number of 0 or more.');
            }

            $newImage = saveRewardImage($_FILES['image'] ?? []);

            if ($rewardId) {

                $stmt = $pdo->prepare('SELECT image FROM rewards WHERE id = ?');
                $stmt->execute([$rewardId]);
                $oldImage = $stmt->fetchColumn();

                if ($oldImage === false) {
                    deleteRewardImage($newImage);
                    throw new RuntimeException('Reward not found.');
                }

                $pdo->prepare(
                    'UPDATE rewards
                     SET name = ?, description = ?, points_required = ?, stock = ?,
                         is_active = ?, image = ?
                     WHERE id = ?'
                )->execute([
                    $name, $description, $points, $stock, $isActive,
                    $newImage !== '' ? $newImage : $oldImage,
                    $rewardId,
                ]);

                if ($newImage !== '') {
                    deleteRewardImage($oldImage);
                }
                setFlash('success', 'Reward updated successfully.');

            } else {

                $pdo->prepare(
                    'INSERT INTO rewards (name, description, points_required, stock, image, is_active)
                     VALUES (?, ?, ?, ?, ?, ?)'
                )->execute([
                    $name, $description, $points, $stock,
                    $newImage !== '' ? $newImage : null,
                    $isActive,
                ]);
                setFlash('success', 'Reward added successfully.');
            }

        } elseif ($action === 'toggle' && $rewardId) {

            $stmt = $pdo->prepare('UPDATE rewards SET is_active = 1 - is_active WHERE id = ?');
            $stmt->execute([$rewardId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Reward not found.');
            }
            setFlash('success', 'Reward status updated.');

        } elseif ($action === 'stock' && $rewardId) {

            $change = filter_input(INPUT_POST, 'change', FILTER_VALIDATE_INT);
            if ($change === false || $change === null || $change === 0 || abs($change) > 100000) {
                throw new RuntimeException('Enter a non-zero whole number (use a minus sign to remove stock).');
            }

            // Never allow stock to go below zero.
            $stmt = $pdo->prepare(
                'UPDATE rewards SET stock = stock + ? WHERE id = ? AND stock + ? >= 0'
            );
            $stmt->execute([$change, $rewardId, $change]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Stock cannot go below zero, or the reward was not found.');
            }
            setFlash('success', 'Stock updated.');

        } else {
            throw new RuntimeException('Invalid request.');
        }

    } catch (RuntimeException $e) {
        setFlash('danger', $e->getMessage());
    } catch (Throwable $e) {
        error_log('Reward admin error: ' . $e->getMessage());
        setFlash('danger', 'Something went wrong. Please try again.');
    }

    header('Location: rewards.php');
    exit;
}

/* ------------------------------------------------------------------
 * Data for the page
 * ------------------------------------------------------------------ */
$editing = null;
$showForm = isset($_GET['add']);

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId) {
    $stmt = $pdo->prepare('SELECT * FROM rewards WHERE id = ?');
    $stmt->execute([$editId]);
    $editing = $stmt->fetch() ?: null;
    $showForm = $editing !== null;
}

$rewards = $pdo->query(
    "SELECT rw.*,
            (SELECT COUNT(*) FROM redemptions r WHERE r.reward_id = rw.id) AS times_redeemed
     FROM rewards rw
     ORDER BY rw.is_active DESC, rw.points_required ASC, rw.id ASC"
)->fetchAll();

$activeCount = count(array_filter($rewards, fn($r) => (int)$r['is_active'] === 1));
$lowStock = count(array_filter($rewards, fn($r) => (int)$r['stock'] <= 3));

$pageTitle = 'Rewards';
$pageSubtitle = 'Add, edit and manage the rewards customers can redeem.';
require '../includes/admin-header.php';
echo renderFlash();
?>

<div class="summary-grid">
    <div class="summary-chip"><p>Total rewards</p><h3><?= count($rewards) ?></h3></div>
    <div class="summary-chip"><p>Active</p><h3 class="points-plus"><?= $activeCount ?></h3></div>
    <div class="summary-chip"><p>Low or out of stock (≤ 3)</p><h3 class="<?= $lowStock ? 'points-minus' : '' ?>"><?= $lowStock ?></h3></div>
</div>

<?php if ($showForm): ?>
    <div class="panel" id="rewardForm">
        <div class="panel-header">
            <h5><?= $editing ? 'Edit reward' : 'Add new reward' ?></h5>
            <a href="rewards.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
        </div>

        <form method="POST" enctype="multipart/form-data" class="admin-form row g-3">
            <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
            <input type="hidden" name="action" value="save">
            <?php if ($editing): ?>
                <input type="hidden" name="reward_id" value="<?= (int)$editing['id'] ?>">
            <?php endif; ?>

            <div class="col-md-6">
                <label class="form-label">Reward name</label>
                <input type="text" name="name" class="form-control" maxlength="150" required
                       value="<?= escape($editing['name'] ?? '') ?>">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label">Points required</label>
                <input type="number" name="points_required" class="form-control" min="1" required
                       value="<?= escape($editing['points_required'] ?? '') ?>">
            </div>
            <div class="col-md-3 col-6">
                <label class="form-label">Stock</label>
                <input type="number" name="stock" class="form-control" min="0" required
                       value="<?= escape($editing['stock'] ?? '0') ?>">
            </div>
            <div class="col-12">
                <label class="form-label">Description</label>
                <textarea name="description" class="form-control" rows="3" maxlength="1000"><?= escape($editing['description'] ?? '') ?></textarea>
            </div>
            <div class="col-md-8">
                <label class="form-label">Image (JPG, PNG or WEBP, max 2 MB)<?= $editing ? ' — leave empty to keep the current image' : '' ?></label>
                <input type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
            </div>
            <?php if ($editing): ?>
                <div class="col-md-4 d-flex align-items-end">
                    <img class="thumb" src="<?= escape(imageSrc($editing['image'])) ?>" alt="Current image">
                </div>
            <?php endif; ?>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="is_active" id="isActive" value="1"
                        <?= (!$editing || (int)$editing['is_active'] === 1) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="isActive">Active (visible to customers)</label>
                </div>
            </div>
            <div class="col-12">
                <button class="btn btn-kr"><?= $editing ? 'Save changes' : 'Add reward' ?></button>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="panel">
    <div class="panel-header">
        <h5>All rewards</h5>
        <a href="rewards.php?add=1#rewardForm" class="btn btn-kr btn-sm">+ Add reward</a>
    </div>

    <?php if (!$rewards): ?>
        <div class="empty-state">
            <span class="empty-icon">🎁</span>
            <strong>No rewards yet</strong>
            Add your first reward so customers have something to redeem.
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table table-stack">
                <thead>
                <tr><th>Reward</th><th class="num">Points</th><th class="num">Stock</th>
                    <th class="num">Redeemed</th><th>Status</th><th>Manage</th></tr>
                </thead>
                <tbody>
                <?php foreach ($rewards as $rw): ?>
                    <tr>
                        <td data-label="Reward">
                            <div class="d-flex align-items-center gap-3">
                                <img class="thumb" src="<?= escape(imageSrc($rw['image'])) ?>" alt="<?= escape($rw['name']) ?>">
                                <div>
                                    <strong><?= escape($rw['name']) ?></strong>
                                    <span class="cell-sub"><?= escape(mb_strimwidth((string)$rw['description'], 0, 60, '…')) ?></span>
                                </div>
                            </div>
                        </td>
                        <td class="num" data-label="Points"><strong><?= number_format((int)$rw['points_required']) ?></strong></td>
                        <td class="num" data-label="Stock">
                            <?php if ((int)$rw['stock'] <= 0): ?>
                                <span class="status-badge status-cancelled">Out of stock</span>
                            <?php else: ?>
                                <strong><?= number_format((int)$rw['stock']) ?></strong>
                            <?php endif; ?>
                        </td>
                        <td class="num" data-label="Redeemed"><?= (int)$rw['times_redeemed'] ?></td>
                        <td data-label="Status"><?= statusBadge($rw['is_active'] ? 'active' : 'inactive') ?></td>
                        <td data-label="Manage">
                            <div class="d-flex flex-wrap gap-2 align-items-center">
                                <a class="btn btn-outline-primary btn-sm"
                                   href="rewards.php?edit=<?= (int)$rw['id'] ?>#rewardForm">Edit</a>

                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="reward_id" value="<?= (int)$rw['id'] ?>">
                                    <button class="btn btn-sm <?= $rw['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                        <?= $rw['is_active'] ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                </form>

                                <form method="POST" class="d-flex gap-1">
                                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                    <input type="hidden" name="action" value="stock">
                                    <input type="hidden" name="reward_id" value="<?= (int)$rw['id'] ?>">
                                    <input type="number" name="change" class="form-control form-control-sm"
                                           style="width:84px" placeholder="± stock" required
                                           aria-label="Change stock for <?= escape($rw['name']) ?>">
                                    <button class="btn btn-outline-secondary btn-sm">Update</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require '../includes/admin-footer.php'; ?>
