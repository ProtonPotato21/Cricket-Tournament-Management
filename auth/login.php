<?php
/**
 * Feature 0 — Login.
 * Email + password authentication against APP_USER with password_verify().
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/icons.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$errors = [];
$email = '';
$loggedOut = isset($_GET['logged_out']);

if (is_post()) {
    $email = trim((string)($_POST['email'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!csrf_verify()) {
        $errors[] = 'Your session security token was invalid or expired. Please try again.';
    } elseif ($email === '' || $password === '') {
        $errors[] = 'Please enter both your email address and password.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        $stmt = db()->prepare('SELECT user_id, name, email, password_hash, role FROM app_user WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            // Upgrade the hash automatically if PHP's default algorithm/cost changes.
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $newHash = password_hash($password, PASSWORD_DEFAULT);
                $update = db()->prepare('UPDATE app_user SET password_hash = ? WHERE user_id = ?');
                $update->execute([$newHash, $user['user_id']]);
            }

            login_user($user);
            flash('success', 'Welcome back, ' . $user['name'] . '! You are signed in as ' . $user['role'] . '.');
            redirect('dashboard.php');
        }

        // Deliberately generic message so account existence is not revealed.
        $errors[] = 'Invalid email or password. Please check your credentials and try again.';
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sign in to the Cricket Tournament Management System">
    <title>Sign in &middot; CricketMS</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="auth-body">
<div class="auth-shell">
    <section class="auth-hero" aria-label="About the system">
        <div class="auth-hero-top">
            <span class="brand-mark brand-mark-lg"><?= icon('cricket', 30) ?></span>
            <span class="brand-name brand-name-light">Cricket<span>MS</span></span>
        </div>

        <div class="auth-hero-copy">
            <span class="auth-kicker">Tournament Desk</span>
            <h1>Every tournament,<br>one clean scorebook.</h1>
            <p>Plan competitions, register teams, build squads and keep every record in a properly normalised MySQL database.</p>
        </div>

        <ul class="auth-feature-list">
            <li>
                <span class="auth-feature-icon"><?= icon('trophy', 20) ?></span>
                <span><strong>Tournament management</strong>Formats, dates, ball limits and points rules.</span>
            </li>
            <li>
                <span class="auth-feature-icon"><?= icon('clipboard', 20) ?></span>
                <span><strong>Team registrations</strong>Register teams into tournaments with a manager record.</span>
            </li>
            <li>
                <span class="auth-feature-icon"><?= icon('squad', 20) ?></span>
                <span><strong>Squad &amp; captain control</strong>Jersey numbers, captaincy and multi-entry players.</span>
            </li>
        </ul>

        <div class="auth-hero-foot">
            <span>18 relational tables</span>
            <span>Explicit SQL</span>
            <span>PHP PDO</span>
        </div>
    </section>

    <section class="auth-panel">
        <div class="login-card">
            <div class="login-brand-mobile">
                <span class="brand-mark"><?= icon('cricket', 24) ?></span>
                <span class="brand-name">Cricket<span>MS</span></span>
            </div>

            <h2>Welcome back</h2>
            <p class="login-sub">Sign in to manage tournaments, teams, players and squads.</p>

            <?php if ($loggedOut): ?>
                <div class="alert alert-success" role="status">
                    <span class="alert-icon"><?= icon('check-circle', 20) ?></span>
                    <span class="alert-text">You have been signed out successfully.</span>
                </div>
            <?php endif; ?>

            <?php foreach ($flashes as $flash):
                $type = in_array($flash['type'] ?? '', ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
                $iconName = $type === 'success' ? 'check-circle' : ($type === 'error' ? 'alert' : 'info');
            ?>
                <div class="alert alert-<?= e($type) ?>" role="status">
                    <span class="alert-icon"><?= icon($iconName, 20) ?></span>
                    <span class="alert-text"><?= e($flash['message'] ?? '') ?></span>
                </div>
            <?php endforeach; ?>

            <?php if ($errors): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-icon"><?= icon('alert', 20) ?></span>
                    <div class="alert-text">
                        <?php if (count($errors) === 1): ?>
                            <?= e($errors[0]) ?>
                        <?php else: ?>
                            <ul class="alert-list">
                                <?php foreach ($errors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('auth/login.php')) ?>" class="login-form" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="email">Email address</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= icon('mail', 18) ?></span>
                        <input type="email" id="email" name="email" value="<?= e($email) ?>"
                               placeholder="you@cricket.local" autocomplete="username"
                               maxlength="150" required autofocus>
                    </div>
                </div>

                <div class="field">
                    <label for="password">Password</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= icon('lock', 18) ?></span>
                        <input type="password" id="password" name="password"
                               placeholder="Enter your password" autocomplete="current-password"
                               required>
                        <button type="button" class="password-toggle" data-password-toggle="#password"
                                aria-label="Show password"><?= icon('eye', 18) ?></button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-block btn-lg">
                    Sign in
                    <?= icon('chevron-right', 18) ?>
                </button>
            </form>

            <p class="login-hint">
                <?= icon('info', 15) ?>
                Use the account provided by your tournament administrator.
            </p>
        </div>

        <p class="auth-copyright">&copy; <?= date('Y') ?> Cricket Tournament Management System &middot; CSE370 Lab Project</p>
    </section>
</div>
<script src="<?= e(url('assets/js/script.js')) ?>"></script>
</body>
</html>
