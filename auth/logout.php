<?php
/**
 * Feature 0 — Logout.
 * POST only (with CSRF token), then destroys the session.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

if (!is_post()) {
    redirect(is_logged_in() ? 'dashboard.php' : 'auth/login.php');
}

if (!csrf_verify()) {
    flash('error', 'Your session security token was invalid. Please use the logout button and try again.');
    redirect(is_logged_in() ? 'dashboard.php' : 'auth/login.php');
}

logout_user();
redirect('auth/login.php?logged_out=1');
