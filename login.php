<?php

require_once 'config/bootstrap.php';

// Validate the QR return destination.
$return = $_GET['return'] ?? $_POST['return'] ?? '';

$validReturn = (
    is_string($return) &&
    preg_match('/^scan\.php\?token=[a-f0-9]{64}$/', $return)
);

if (!$validReturn) {
    $return = '';
}

// Redirect already logged-in users.
if (!empty($_SESSION['user'])) {

    if (
        $_SESSION['user']['role'] === 'customer' &&
        $return !== ''
    ) {
        header('Location: ' . $return);
    } elseif ($_SESSION['user']['role'] === 'admin') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: customer/dashboard.php');
    }

    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    // Validate the return destination again from POST.
    $return = $_POST['return'] ?? '';

    if (
        !is_string($return) ||
        !preg_match('/^scan\.php\?token=[a-f0-9]{64}$/', $return)
    ) {
        $return = '';
    }

    if (
        !is_string($password) ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150 ||
        $password === ''
    ) {

        $error = "Invalid email or password.";

    } else {

        try {

            $stmt = $pdo->prepare(
                "SELECT id, name, email, password, role,
                        points_balance, is_active
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->execute([$email]);

            $user = $stmt->fetch();

            if (
                $user &&
                $user['is_active'] == 1 &&
                password_verify($password, $user['password'])
            ) {

                // Prevent session fixation.
                session_regenerate_id(true);

                // Store authenticated user information.
                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'name' => $user['name'],
                    'email' => $user['email'],
                    'role' => $user['role']
                ];

                // Rotate CSRF token after login.
                unset($_SESSION['csrf_token']);

                if ($user['role'] === 'admin') {

                    header('Location: admin/dashboard.php');

                } else {

                    if ($return !== '') {
                        header('Location: ' . $return);
                    } else {
                        header('Location: customer/dashboard.php');
                    }

                }

                exit;

            } else {

                $error = "Invalid email or password.";

            }

        } catch (PDOException $e) {

            error_log("Login error: " . $e->getMessage());

            $error = "Unable to login right now. Please try again.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="theme-color" content="#ffc933">
    <title>Sign In | KiddoRewards</title>

    <link rel="stylesheet" href="assets/css/auth.css">

</head>

<body>

<div class="auth-page">

    <div class="auth-wrapper">

        <!-- LEFT BRAND PANEL -->

        <div class="auth-brand">

            <div class="brand-shape"></div>
            <span class="float-toy t1">🧸</span><span class="float-toy t2">🚂</span><span class="float-toy t3">🧩</span>
            <span class="float-toy t4">🪀</span><span class="float-toy t5">⭐</span><span class="float-toy t6">🎈</span>

            <div class="brand-content">

                <div class="brand-logo">
                    🎁
                </div>

                <div class="brand-name">
                    KIDDOREWARDS
                </div>

                <p class="brand-tagline">
                    Every Purchase. Every Point. Every Reward.
                </p>

            </div>

        </div>

        <!-- RIGHT LOGIN PANEL -->

        <div class="auth-form-panel">

            <div class="auth-form">

                <h2 class="auth-heading">Sign in</h2>

                <p class="auth-subheading">
                    Sign in if you have an account here.
                </p>

                <?php if ($return !== ''): ?>
                    <div class="auth-qr-note">
                        <span>📷</span>
                        <div><strong>QR code scanned!</strong><br>Sign in to claim your reward points.</div>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['registered'])): ?>

                    <div class="auth-success">
                        Registration successful! Please sign in.
                    </div>

                <?php endif; ?>

                <?php if ($error): ?>

                    <div class="auth-error">
                        <?= escape($error) ?>
                    </div>

                <?php endif; ?>

                <form method="POST">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= escape(csrf_token()) ?>"
                    >

                    <!-- Preserve QR return URL during login -->

                    <input
                        type="hidden"
                        name="return"
                        value="<?= escape($return) ?>"
                    >

                    <div class="auth-field">

                        <label>Your email</label>

                        <input
                            type="email"
                            name="email"
                            class="auth-input"
                            placeholder="Enter your email"
                            maxlength="150"
                            autocomplete="email"
                            required
                        >

                    </div>

                    <div class="auth-field">

                        <label>Password</label>

                        <div class="auth-input-wrap">

                            <input
                                type="password"
                                name="password"
                                id="password"
                                class="auth-input password-input"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >

                            <button
                                type="button"
                                class="toggle-password"
                                onclick="togglePassword()"
                                aria-label="Show password"
                                id="passwordToggle"
                            >
                                👁
                            </button>

                        </div>

                    </div>

                    <button type="submit" class="auth-submit">
                        SIGN IN
                    </button>

                </form>

                <div class="auth-footer">

                    Not a member?

                    <a href="register.php<?= $return !== '' ? '?return=' . rawurlencode($return) : '' ?>">
                        Sign up
                    </a>

                </div>

            </div>

        </div>

    </div>

</div>

<script>

function togglePassword() {

    const password = document.getElementById("password");
    const toggle = document.getElementById("passwordToggle");

    if (password.type === "password") {

        password.type = "text";
        toggle.textContent = "🙈";
        toggle.setAttribute("aria-label", "Hide password");

    } else {

        password.type = "password";
        toggle.textContent = "👁";
        toggle.setAttribute("aria-label", "Show password");

    }

}

</script>

<script src="assets/js/kiddo.js"></script>
</body>
</html>
