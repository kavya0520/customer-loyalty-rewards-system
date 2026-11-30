<?php

require_once '../config/bootstrap.php';

requireCustomer();

$userId = $_SESSION['user']['id'];

$errors = [];
$success = '';

/** Load the current customer row. */
function loadCustomer(PDO $pdo, int $userId)
{
    $stmt = $pdo->prepare(
        "SELECT id, name, email, phone, points_balance, created_at
         FROM users WHERE id = ? AND is_active = 1"
    );
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

$user = loadCustomer($pdo, (int)$userId);

if (!$user) {
    $_SESSION = [];
    session_destroy();
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $action = postString('action');

    try {

        if ($action === 'profile') {

            $name  = postString('name');
            $phone = postString('phone');

            if ($name === '' || mb_strlen($name) > 100) {
                $errors[] = 'Please enter your name (max 100 characters).';
            }
            if ($phone !== '' && !preg_match('/^[0-9+\-\s()]{7,15}$/', $phone)) {
                $errors[] = 'Please enter a valid phone number (7–15 digits).';
            }

            if (!$errors) {
                $pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?')
                    ->execute([$name, $phone !== '' ? $phone : null, $userId]);

                $_SESSION['user']['name'] = $name;
                $success = 'Your profile has been updated.';
            }

        } elseif ($action === 'password') {

            $current = $_POST['current_password'] ?? '';
            $new     = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';

            if (!is_string($current) || !is_string($new) || !is_string($confirm)) {
                $errors[] = 'Invalid password input.';
            } else {
                $stmt = $pdo->prepare('SELECT password FROM users WHERE id = ?');
                $stmt->execute([$userId]);
                $hash = (string)$stmt->fetchColumn();

                if (!password_verify($current, $hash)) {
                    $errors[] = 'Your current password is incorrect.';
                }
                if (strlen($new) < 8) {
                    $errors[] = 'The new password must contain at least 8 characters.';
                }
                if ($new !== $confirm) {
                    $errors[] = 'The new passwords do not match.';
                }
            }

            if (!$errors) {
                $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);

                // New session ID after a credential change.
                session_regenerate_id(true);
                $success = 'Your password has been changed.';
            }

        } else {
            $errors[] = 'Invalid request.';
        }

    } catch (Throwable $e) {
        error_log('Profile update error: ' . $e->getMessage());
        $errors[] = 'Something went wrong. Please try again.';
    }

    $user = loadCustomer($pdo, (int)$userId) ?: $user;
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - KiddoRewards</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="bg-light">

<?php require_once '../includes/customer-navbar.php'; ?>

<div class="container py-4 py-md-5">

    <h2 class="fw-bold">My Profile</h2>
    <p class="text-muted">Manage your account information.</p>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= escape($success) ?></div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger mb-3">
            <ul class="mb-0">
                <?php foreach ($errors as $e): ?>
                    <li><?= escape($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="row g-4">

        <div class="col-lg-6">
            <div class="page-card h-100">
                <h5 class="mb-3">Account details</h5>

                <form method="POST" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="profile">

                    <div class="mb-3">
                        <label class="form-label" for="name">Full name</label>
                        <input type="text" id="name" name="name" class="form-control" maxlength="100" required
                               value="<?= escape($errors ? postString('name') : $user['name']) ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="email">Email</label>
                        <input type="email" id="email" class="form-control" value="<?= escape($user['email']) ?>" disabled>
                        <div class="form-text">Your email is your login and cannot be changed here.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="phone">Phone (optional)</label>
                        <input type="tel" id="phone" name="phone" class="form-control" maxlength="15"
                               value="<?= escape($user['phone'] ?? '') ?>">
                    </div>

                    <button class="btn btn-primary">Save changes</button>
                </form>

                <hr>
                <p class="mb-1 small text-muted">Member since <?= escape(date('d M Y', strtotime($user['created_at']))) ?></p>
                <p class="mb-0 small text-muted">Points balance:
                    <strong><?= number_format((int)$user['points_balance']) ?></strong></p>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="page-card h-100">
                <h5 class="mb-3">Change password</h5>

                <form method="POST" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?= escape(csrf_token()) ?>">
                    <input type="hidden" name="action" value="password">

                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input type="password" id="current_password" name="current_password"
                               class="form-control" required autocomplete="current-password">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="new_password">New password</label>
                        <input type="password" id="new_password" name="new_password"
                               class="form-control" minlength="8" required autocomplete="new-password">
                        <div class="form-text">At least 8 characters.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="confirm_password">Confirm new password</label>
                        <input type="password" id="confirm_password" name="confirm_password"
                               class="form-control" minlength="8" required autocomplete="new-password">
                    </div>

                    <button class="btn btn-outline-primary">Update password</button>
                </form>
            </div>
        </div>

    </div>
</div>

</body>
</html>
