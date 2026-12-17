<?php
/**
 * Shared page header: <head>, sidebar, top bar and flash notifications.
 * Pages set $pageTitle and $activeNav before including this file.
 */
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/icons.php';
require_login();

$user = current_user();
$pageTitle = $pageTitle ?? 'Dashboard';
$activeNav = $activeNav ?? '';
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Cricket Tournament Management System — CSE370 Database Systems Lab project">
    <title><?= e($pageTitle) ?> &middot; CricketMS</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main-content">Skip to main content</a>
<div class="app-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay" hidden></div>

    <div class="main-panel">
        <header class="topbar">
            <button type="button" class="icon-btn menu-toggle" id="menuToggle"
                    aria-label="Open navigation menu" aria-controls="sidebar" aria-expanded="false">
                <?= icon('menu', 22) ?>
            </button>
            <div class="topbar-title">
                <span class="topbar-eyebrow">Cricket Tournament Management</span>
                <h1><?= e($pageTitle) ?></h1>
            </div>
            <div class="topbar-user">
                <div class="avatar" aria-hidden="true"><?= e(initials((string)$user['name'])) ?></div>
                <div class="topbar-user-meta">
                    <span class="topbar-user-name"><?= e($user['name']) ?></span>
                    <span class="role-badge role-<?= e(strtolower((string)$user['role'])) ?>"><?= e($user['role']) ?></span>
                </div>
            </div>
        </header>

        <main class="page-content" id="main-content">
            <?php if ($flashes): ?>
                <div class="flash-stack" aria-live="polite">
                    <?php foreach ($flashes as $flash):
                        $type = in_array($flash['type'] ?? '', ['success', 'error', 'info'], true) ? $flash['type'] : 'info';
                        $iconName = $type === 'success' ? 'check-circle' : ($type === 'error' ? 'alert' : 'info');
                    ?>
                        <div class="alert alert-<?= e($type) ?>" role="status">
                            <span class="alert-icon"><?= icon($iconName, 20) ?></span>
                            <span class="alert-text"><?= e($flash['message'] ?? '') ?></span>
                            <button type="button" class="alert-close" data-dismiss-alert aria-label="Dismiss notification">
                                <?= icon('close', 16) ?>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
