<?php
/**
 * Entry point: send visitors to the dashboard when signed in,
 * otherwise to the login page.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

redirect(is_logged_in() ? 'dashboard.php' : 'auth/login.php');
