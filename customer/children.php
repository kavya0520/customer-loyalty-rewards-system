<?php

require_once '../config/bootstrap.php';

requireCustomer();

$userId = (int)$_SESSION['user']['id'];
$maxChildren = 10;

$errors = [];

$stmt = $pdo->prepare('SELECT name FROM users WHERE id = ? AND is_active = 1');
$stmt->execute([$userId]);
if (!$stmt->fetch()) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $action = postString('action');

    try {

        if ($action === 'add') {

            $displayName = postString('display_name');
            $ageGroup = postString('age_group');

            if ($displayName === '' || mb_strlen($displayName) > 50) {
                $errors[] = 'Please enter a name or nickname (max 50 characters).';
            }
            if (!in_array($ageGroup, ageGroupOptions(), true)) {
                $errors[] = 'Please choose a valid age group.';
            }

            $stmt = $pdo->prepare('SELECT COUNT(*) FROM child_profiles WHERE parent_id = ?');
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() >= $maxChildren) {
                $errors[] = "You can add up to $maxChildren children.";
            }

            if (!$errors) {
                $pdo->prepare(
                    'INSERT INTO child_profiles (parent_id, display_name, age_group) VALUES (?, ?, ?)'
                )->execute([$userId, $displayName, $ageGroup]);

                setFlash('success', 'Child profile added.');
                header('Location: children.php');
                exit;
            }

        } elseif ($action === 'delete') {

            $childId = filter_input(INPUT_POST, 'child_id', FILTER_VALIDATE_INT);

            if ($childId) {
                // parent_id in the WHERE clause stops customers deleting someone else's profile.
                $stmt = $pdo->prepare('DELETE FROM child_profiles WHERE id = ? AND parent_id = ?');
                $stmt->execute([$childId, $userId]);

                setFlash($stmt->rowCount() ? 'success' : 'danger',
                    $stmt->rowCount() ? 'Child profile removed.' : 'Child profile not found.');
            }
            header('Location: children.php');
            exit;

        } else {
            $errors[] = 'Invalid request.';
        }

    } catch (Throwable $e) {
        error_log('Child profile error: ' . $e->getMessage());
        $errors[] = 'Something went wrong. Please try again.';
    }
}

$stmt = $pdo->prepare(
    'SELECT id, display_name, age_group, created_at
     FROM child_profiles WHERE parent_id = ? ORDER BY id DESC'
);
$stmt->execute([$userId]);
$children = $stmt->fetchAll();

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Children - KiddoRewards</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">

<?php require_once '../includes/customer-navbar.php'; ?>

<div class="container py-4 py-md-5">

    <h2 class="fw-bold">My Children</h2>
    <p class="text-muted">
        Add the children you buy toys for. Please use a nickname instead of a full name.
    </p>

    <?= renderFlash() ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($errors as $e): ?><li><?= escape($e) ?></li><?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <div class="col-lg-4">
            <div class="page-card">
                <h5 class="mb-3">Add a child</h5>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="add">

                    <div class="mb-3">
                        <label class="form-label" for="display_name">Name or nickname</label>
                        <input type="text" id="display_name" name="display_name" class="form-control"
                               maxlength="50" required value="<?= escape(postString('display_name')) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="age_group">Age group</label>
                        <select id="age_group" name="age_group" class="form-select" required>
                            <option value="">Select age group</option>
                            <?php foreach (ageGroupOptions() as $age): ?>
                                <option value="<?= escape($age) ?>"
                                    <?= postString('age_group') === $age ? 'selected' : '' ?>><?= escape($age) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button class="btn btn-primary w-100">Add child</button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="page-card">
                <h5 class="mb-3">Your children (<?= count($children) ?>/<?= $maxChildren ?>)</h5>

                <?php if (!$children): ?>
                    <div class="empty-state">
                        <span class="empty-icon">🧒</span>
                        <strong>No children added yet</strong>
                        Add a child to keep track of who the toys are for.
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($children as $c): ?>
                            <div class="col-sm-6">
                                <div class="border rounded-4 p-3 d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?= escape($c['display_name']) ?></strong><br>
                                        <span class="badge text-bg-light"><?= escape($c['age_group'] ?: 'No age group') ?></span>
                                    </div>
                                    <form method="POST"
                                          onsubmit="return confirm('Remove this child profile?')">
                                        <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="child_id" value="<?= (int)$c['id'] ?>">
                                        <button class="btn btn-outline-danger btn-sm">Remove</button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

</body>
</html>
