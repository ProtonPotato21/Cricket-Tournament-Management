<?php
/**
 * Feature 2A — Team Management: list and search teams.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login();

$search = trim((string)($_GET['search'] ?? ''));

$sql = 'SELECT tm.team_id, tm.team_name, tm.department,
               (SELECT COUNT(*) FROM team_entry te WHERE te.team_id = tm.team_id) AS registration_count,
               (SELECT COUNT(*) FROM team_entry te2
                  INNER JOIN tournament t2 ON t2.tournament_id = te2.tournament_id
                 WHERE te2.team_id = tm.team_id AND t2.end_date >= CURDATE()) AS active_registration_count,
               (SELECT COUNT(*) FROM squad_member sm
                  INNER JOIN team_entry te3 ON te3.entry_id = sm.entry_id
                 WHERE te3.team_id = tm.team_id) AS squad_assignments
        FROM team tm';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE tm.team_name LIKE ? OR tm.department LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like];
}
$sql .= ' ORDER BY tm.team_name ASC, tm.team_id ASC';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$teams = $stmt->fetchAll();

$pageTitle = 'Teams';
$activeNav = 'teams';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 2A &middot; Team Management</span>
        <h2>Team directory</h2>
        <p class="page-sub">
            <?= count($teams) ?> <?= count($teams) === 1 ? 'team' : 'teams' ?><?= $search !== '' ? ' matching “' . e($search) . '”' : '' ?>.
            Teams exist independently of tournaments; register them through Team Registrations.
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('teams/registrations.php')) ?>"><?= icon('clipboard', 17) ?> Registrations</a>
        <a class="btn btn-primary" href="<?= e(url('teams/create.php')) ?>"><?= icon('plus', 18) ?> New team</a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('teams/index.php')) ?>" class="search-form" role="search">
        <span class="search-icon"><?= icon('search', 18) ?></span>
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search by team name or department…" aria-label="Search teams">
        <button type="submit" class="btn btn-secondary">Search</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('teams/index.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!$teams): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('users', 30) ?></span>
            <?php if ($search !== ''): ?>
                <h3>No teams match “<?= e($search) ?>”</h3>
                <p>Try a different team name or department.</p>
                <a class="btn btn-secondary" href="<?= e(url('teams/index.php')) ?>">Clear search</a>
            <?php else: ?>
                <h3>No teams yet</h3>
                <p>Create a team first, then register it into a tournament from the Team Registrations page.</p>
                <a class="btn btn-primary" href="<?= e(url('teams/create.php')) ?>"><?= icon('plus', 18) ?> Create team</a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="card table-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Team</th>
                        <th scope="col">Department</th>
                        <th scope="col">Tournament registrations</th>
                        <th scope="col">Squad assignments</th>
                        <th scope="col" class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($teams as $team): ?>
                        <tr>
                            <td>
                                <div class="entity-cell">
                                    <span class="avatar avatar-sm avatar-green" aria-hidden="true"><?= e(initials((string)$team['team_name'])) ?></span>
                                    <div class="cell-title">
                                        <span class="strong"><?= e($team['team_name']) ?></span>
                                        <span class="cell-sub">Team #<?= (int)$team['team_id'] ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?= $team['department'] !== null && $team['department'] !== '' ? e($team['department']) : '<span class="muted">Not specified</span>' ?></td>
                            <td>
                                <span class="pill pill-soft"><?= (int)$team['registration_count'] ?> <?= (int)$team['registration_count'] === 1 ? 'entry' : 'entries' ?></span>
                            </td>
                            <td>
                                <span class="muted"><?= (int)$team['squad_assignments'] ?> player <?= (int)$team['squad_assignments'] === 1 ? 'slot' : 'slots' ?></span>
                            </td>
                            <td>
                                <div class="action-group">
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('teams/register.php?team_id=' . (int)$team['team_id'])) ?>" title="Register this team in a tournament">
                                        <?= icon('user-plus', 15) ?> Register
                                    </a>
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('teams/edit.php?id=' . (int)$team['team_id'])) ?>" title="Edit team">
                                        <?= icon('edit', 15) ?> Edit
                                    </a>
                                    <?php if (is_admin()): ?>
                                        <form method="post" action="<?= e(url('teams/delete.php')) ?>" class="inline-form"
                                              data-confirm="Delete team “<?= e($team['team_name']) ?>”? This cannot be undone.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="team_id" value="<?= (int)$team['team_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft" title="Delete team">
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
            <span>Showing <?= count($teams) ?> <?= count($teams) === 1 ? 'team' : 'teams' ?></span>
            <span class="muted"><?= icon('info', 14) ?> A team with tournament registrations cannot be deleted.</span>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
