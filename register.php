<?php

require_once 'config/bootstrap.php';

// Validate the QR return destination (same rule as login.php).
$return = $_GET['return'] ?? $_POST['return'] ?? '';

if (
    !is_string($return) ||
    !preg_match('/^scan\.php\?token=[a-f0-9]{64}$/', $return)
) {
    $return = '';
}

if (!empty($_SESSION['user'])) {
    if ($_SESSION['user']['role'] === 'customer' && $return !== '') {
        header('Location: ' . $return);
    } else {
        header('Location: customer/dashboard.php');
    }
    exit;
}

$error = '';
$name = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf_token();

    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (
        !is_string($password) ||
        !is_string($confirmPassword)
    ) {
        $error = "Invalid password input.";

    } elseif (
        $name === '' ||
        strlen($name) > 100 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 150
    ) {
        $error = "Please enter valid registration details.";

    } elseif (
        $phone !== '' &&
        !preg_match('/^[0-9+\-\s()]{7,15}$/', $phone)
    ) {
        $error = "Please enter a valid phone number.";

    } elseif (strlen($password) < 8) {
        $error = "Password must contain at least 8 characters.";

    } elseif ($password !== $confirmPassword) {
        $error = "Passwords do not match.";

    } else {

        try {

            $check = $pdo->prepare(
                "SELECT id FROM users WHERE email = ?"
            );

            $check->execute([$email]);

            if ($check->fetch()) {

                $error = "This email is already registered.";

            } else {

                $hashedPassword = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (name, email, phone, password, role)
                    VALUES (?, ?, ?, ?, 'customer')"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $phone !== '' ? $phone : null,
                    $hashedPassword
                ]);

                if ($return !== '') {

                    // Came from a QR scan: sign the new customer in
                    // automatically and send them back to claim points.
                    $newUserId = (int)$pdo->lastInsertId();

                    session_regenerate_id(true);

                    $_SESSION['user'] = [
                        'id' => $newUserId,
                        'name' => $name,
                        'email' => $email,
                        'role' => 'customer'
                    ];

                    unset($_SESSION['csrf_token']);

                    header('Location: ' . $return);
                    exit;
                }

                header('Location: login.php?registered=1');
                exit;
            }

        } catch (PDOException $e) {

            error_log("Registration error: " . $e->getMessage());

            if ($e->getCode() === '23000') {
                $error = "This email is already registered.";
            } else {
                $error = "Registration failed. Please try again.";
            }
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
    <title>Sign Up | KiddoRewards</title>

    <link rel="stylesheet" href="assets/css/auth.css">
</head>

<body>

<div class="auth-page">

    <div class="auth-wrapper auth-register-wrapper">

        <!-- BRAND PANEL -->
        <div class="auth-brand">

            <div class="brand-shape"></div>
            <span class="float-toy t1">🧸</span><span class="float-toy t2">🚂</span><span class="float-toy t3">🧩</span>
            <span class="float-toy t4">🪀</span><span class="float-toy t5">⭐</span><span class="float-toy t6">🎈</span>

            <div class="brand-content">

                <div class="brand-logo">🎁</div>

                <div class="brand-name">KIDDOREWARDS</div>

                <p class="brand-tagline">
                    Every Purchase. Every Point. Every Reward.
                </p>

            </div>

        </div>

        <!-- REGISTRATION FORM -->
        <div class="auth-form-panel auth-register-panel">

            <div class="auth-form">

                <h2 class="auth-heading">Create Account</h2>

                <p class="auth-subheading">
                    Join our rewards club and start earning points.
                </p>

                <?php if ($return !== ''): ?>
                    <div class="auth-qr-note">
                        <span>📷</span>
                        <div><strong>QR code scanned!</strong><br>Create an account or <a href="login.php?return=<?= rawurlencode($return) ?>">sign in</a> to claim your reward points.</div>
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

                    <input
                        type="hidden"
                        name="return"
                        value="<?= escape($return) ?>"
                    >

                    <div class="auth-field">

                        <label>Full Name</label>

                        <input
                            type="text"
                            name="name"
                            class="auth-input"
                            placeholder="Enter your full name"
                            maxlength="100"
                            value="<?= escape($name) ?>"
                            required
                        >

                    </div>

                    <div class="auth-field">

                        <label>Email Address</label>

                        <input
                            type="email"
                            name="email"
                            class="auth-input"
                            placeholder="Enter your email"
                            maxlength="150"
                            value="<?= escape($email) ?>"
                            required
                        >

                    </div>

                    <div class="auth-field">

                        <label>Phone Number</label>

                        <input
                            type="tel"
                            name="phone"
                            class="auth-input"
                            placeholder="Enter your phone number"
                            maxlength="15"
                            value="<?= escape($phone) ?>"
                        >

                    </div>

                    <div class="auth-field">

                        <label>Password</label>

                        <input
                            type="password"
                            name="password"
                            class="auth-input"
                            placeholder="Create a password"
                            minlength="8"
                            required
                        >

                    </div>

                    <div class="auth-field">

                        <label>Confirm Password</label>

                        <input
                            type="password"
                            name="confirm_password"
                            class="auth-input"
                            placeholder="Confirm your password"
                            minlength="8"
                            required
                        >

                    </div>

                    <button type="submit" class="auth-submit">
                        CREATE ACCOUNT
                    </button>

                </form>

                <div class="auth-footer">

                    Already have an account?

                    <a href="login.php<?= $return !== '' ? '?return=' . rawurlencode($return) : '' ?>">Sign in</a>

                </div>

            </div>

        </div>

    </div>

</div>

<script src="assets/js/kiddo.js"></script>
</body>
</html>

