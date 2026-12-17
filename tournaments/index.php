<?php
/**
 * Feature 1 — Tournament Management: list, search and delete entry point.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$search = trim((string)($_GET['search'] ?? ''));

$sql = 'SELECT t.tournament_id, t.tournament_name, t.match_format, t.tournament_type,
               t.start_date, t.end_date, t.default_ball_limit,
               t.win_points, t.loss_points, t.tie_points, t.no_result_points,
               u.name AS created_by_name,
               (SELECT COUNT(*) FROM team_entry te WHERE te.tournament_id = t.tournament_id) AS registered_teams,
               (SELECT COUNT(*) FROM tournament_stage ts WHERE ts.tournament_id = t.tournament_id) AS stage_count
        FROM tournament t
        LEFT JOIN app_user u ON u.user_id = t.created_by';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE t.tournament_name LIKE ? OR t.match_format LIKE ? OR t.tournament_type LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like];
}
$sql .= ' ORDER BY t.start_date DESC, t.tournament_id DESC';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$tournaments = $stmt->fetchAll();

$pageTitle = 'Tournaments';
$activeNav = 'tournaments';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 1 &middot; Tournament Management</span>
        <h2>Tournament directory</h2>
        <p class="page-sub">
            <?= count($tournaments) ?> <?= count($tournaments) === 1 ? 'tournament' : 'tournaments' ?><?= $search !== '' ? ' matching “' . e($search) . '”' : '' ?>.
            Create competitions, review details and manage their lifecycle.
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>">
            <?= icon('plus', 18) ?> New tournament
        </a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('tournaments/index.php')) ?>" class="search-form" role="search">
        <span class="search-icon"><?= icon('search', 18) ?></span>
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search by name, format or type…" aria-label="Search tournaments">
        <button type="submit" class="btn btn-secondary">Search</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('tournaments/index.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!$tournaments): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('trophy', 30) ?></span>
            <?php if ($search !== ''): ?>
                <h3>No tournaments match “<?= e($search) ?>”</h3>
                <p>Try a different tournament name, format or type.</p>
                <a class="btn btn-secondary" href="<?= e(url('tournaments/index.php')) ?>">Clear search</a>
            <?php else: ?>
                <h3>No tournaments yet</h3>
                <p>Create your first tournament to start registering teams, players and fixtures.</p>
                <a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>"><?= icon('plus', 18) ?> Create tournament</a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="card table-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Tournament</th>
                        <th scope="col">Format &amp; ball limit</th>
                        <th scope="col">Schedule</th>
                        <th scope="col">Points (W / L / T / NR)</th>
                        <th scope="col">Teams</th>
                        <th scope="col" class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tournaments as $t): ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <a class="table-link" href="<?= e(url('tournaments/view.php?id=' . (int)$t['tournament_id'])) ?>">
                                        <?= e($t['tournament_name']) ?>
                                    </a>
                                    <span class="cell-sub"><?= e($t['tournament_type']) ?></span>
                                </div>
                            </td>
                            <td>
                                <span class="format-badge"><?= e($t['match_format']) ?></span>
                                <span class="cell-sub block"><?= (int)$t['default_ball_limit'] ?> balls / innings</span>
                            </td>
                            <td>
                                <span class="date-range"><?= e(format_date($t['start_date'])) ?></span>
                                <span class="cell-sub block">to <?= e(format_date($t['end_date'])) ?></span>
                            </td>
                            <td>
                                <span class="points-chip"><b><?= (int)$t['win_points'] ?></b> / <?= (int)$t['loss_points'] ?> / <?= (int)$t['tie_points'] ?> / <?= (int)$t['no_result_points'] ?></span>
                            </td>
                            <td>
                                <span class="pill pill-soft"><?= (int)$t['registered_teams'] ?> <?= (int)$t['registered_teams'] === 1 ? 'team' : 'teams' ?></span>
                            </td>
                            <td>
                                <div class="action-group">
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('tournaments/view.php?id=' . (int)$t['tournament_id'])) ?>" title="View details">
                                        <?= icon('eye', 15) ?> View
                                    </a>
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('tournaments/edit.php?id=' . (int)$t['tournament_id'])) ?>" title="Edit tournament">
                                        <?= icon('edit', 15) ?> Edit
                                    </a>
                                    <?php if (is_admin()): ?>
                                        <form method="post" action="<?= e(url('tournaments/delete.php')) ?>" class="inline-form"
                                              data-confirm="Delete tournament “<?= e($t['tournament_name']) ?>”? This cannot be undone.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="tournament_id" value="<?= (int)$t['tournament_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft" title="Delete tournament">
                                                <?= icon('trash', 15) ?> Delete
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="table-foot">
            <span>Showing <?= count($tournaments) ?> <?= count($tournaments) === 1 ? 'tournament' : 'tournaments' ?></span>
            <span class="muted"><?= icon('info', 14) ?> Deletion is blocked while a tournament has dependent records.</span>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
