<?php
/**
 * Application sidebar navigation.
 * Expects $activeNav (string) from the page, e.g. 'dashboard', 'tournaments'.
 */
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}
$activeNav = $activeNav ?? '';
$navGroups = [
    'Workspace' => [
        ['key' => 'dashboard',     'label' => 'Dashboard',          'href' => 'dashboard.php',           'icon' => 'dashboard'],
        ['key' => 'tournaments',   'label' => 'Tournaments',        'href' => 'tournaments/index.php',   'icon' => 'trophy'],
        ['key' => 'teams',         'label' => 'Teams',              'href' => 'teams/index.php',         'icon' => 'users'],
        ['key' => 'registrations', 'label' => 'Team Registrations', 'href' => 'teams/registrations.php', 'icon' => 'clipboard'],
        ['key' => 'players',       'label' => 'Players',            'href' => 'players/index.php',       'icon' => 'player'],
        ['key' => 'squad',         'label' => 'Squad Management',   'href' => 'players/squad.php',       'icon' => 'squad'],
    ],
    'Competition' => [
        ['key' => 'groups',   'label' => 'Groups & Stages',   'href' => 'groups/index.php',   'icon' => 'layers'],
        ['key' => 'venues',   'label' => 'Venues',            'href' => 'venues/index.php',   'icon' => 'map-pin'],
        ['key' => 'matches',  'label' => 'Matches & Scoring', 'href' => 'matches/index.php',  'icon' => 'target'],
        ['key' => 'knockout', 'label' => 'Knockout Stage',    'href' => 'knockout/index.php', 'icon' => 'git-branch'],
    ],
    'Analytics' => [
        ['key' => 'standings', 'label' => 'Points Table',      'href' => 'standings/index.php', 'icon' => 'bar-chart'],
        ['key' => 'stats',     'label' => 'Player Statistics', 'href' => 'stats/index.php',     'icon' => 'award'],
        ['key' => 'reports',   'label' => 'History & Reports', 'href' => 'reports/index.php',   'icon' => 'file-text'],
    ],
];
?>
<aside class="sidebar" id="sidebar" aria-label="Sidebar navigation">
    <a class="brand" href="<?= e(url('dashboard.php')) ?>">
        <span class="brand-mark"><?= icon('cricket', 26) ?></span>
        <span class="brand-text">
            <span class="brand-name">Cricket<span>MS</span></span>
            <span class="brand-tag">Tournament Desk</span>
        </span>
    </a>

    <nav class="sidebar-nav">
        <?php $groupIdx = 0; foreach ($navGroups as $groupLabel => $items): ?>
            <p class="nav-label<?= $groupIdx > 0 ? ' nav-label-spaced' : '' ?>"><?= e($groupLabel) ?></p>
            <?php foreach ($items as $item): ?>
                <a class="nav-link<?= $activeNav === $item['key'] ? ' active' : '' ?>"
                   href="<?= e(url($item['href'])) ?>"
                   <?= $activeNav === $item['key'] ? 'aria-current="page"' : '' ?>>
                    <?= icon($item['icon'], 19) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        <?php $groupIdx++; endforeach; ?>

        <p class="nav-label nav-label-spaced">Account</p>
        <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="logout-form">
            <?= csrf_field() ?>
            <button type="submit" class="nav-link nav-logout">
                <?= icon('logout', 19) ?>
                <span>Logout</span>
            </button>
        </form>
    </nav>

    <div class="sidebar-foot">
        <span class="sidebar-foot-dot"></span>
        <div>
            <strong>CSE370 Lab Project</strong>
            <span>Raw SQL &middot; PHP PDO &middot; MySQL</span>
        </div>
    </div>
</aside>
