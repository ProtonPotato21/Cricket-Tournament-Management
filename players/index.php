<?php
/**
 * Feature 3A — Player Management: list and search players.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login();

$search = trim((string)($_GET['search'] ?? ''));

$sql = 'SELECT p.player_id, p.player_name, p.date_of_birth, p.playing_role, p.batting_style, p.bowling_style,
               (SELECT COUNT(*) FROM squad_member sm WHERE sm.player_id = p.player_id) AS squad_count,
               (SELECT COUNT(DISTINCT sm2.entry_id) FROM squad_member sm2 WHERE sm2.player_id = p.player_id) AS entry_count,
               (SELECT COUNT(*) FROM squad_member sm3 WHERE sm3.player_id = p.player_id AND sm3.is_captain = 1) AS captain_count
        FROM player p';
$params = [];
if ($search !== '') {
    $sql .= ' WHERE p.player_name LIKE ? OR p.playing_role LIKE ? OR p.batting_style LIKE ? OR p.bowling_style LIKE ?';
    $like = '%' . $search . '%';
    $params = [$like, $like, $like, $like];
}
$sql .= ' ORDER BY p.player_name ASC, p.player_id ASC';

$stmt = db()->prepare($sql);
$stmt->execute($params);
$players = $stmt->fetchAll();

$pageTitle = 'Players';
$activeNav = 'players';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 3A &middot; Player Management</span>
        <h2>Player directory</h2>
        <p class="page-sub">
            <?= count($players) ?> <?= count($players) === 1 ? 'player' : 'players' ?><?= $search !== '' ? ' matching “' . e($search) . '”' : '' ?>.
            Players are stored once and can be assigned to squads in multiple tournament entries.
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('players/squad.php')) ?>"><?= icon('squad', 17) ?> Squad management</a>
        <a class="btn btn-primary" href="<?= e(url('players/create.php')) ?>"><?= icon('plus', 18) ?> New player</a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('players/index.php')) ?>" class="search-form" role="search">
        <span class="search-icon"><?= icon('search', 18) ?></span>
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Search by name, role or style…" aria-label="Search players">
        <button type="submit" class="btn btn-secondary">Search</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('players/index.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!$players): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('player', 30) ?></span>
            <?php if ($search !== ''): ?>
                <h3>No players match “<?= e($search) ?>”</h3>
                <p>Try a different name, playing role, batting style or bowling style.</p>
                <a class="btn btn-secondary" href="<?= e(url('players/index.php')) ?>">Clear search</a>
            <?php else: ?>
                <h3>No players yet</h3>
                <p>Register your first player, then add them to a team squad from Squad Management.</p>
                <a class="btn btn-primary" href="<?= e(url('players/create.php')) ?>"><?= icon('plus', 18) ?> Register player</a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="card table-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Player</th>
                        <th scope="col">Date of birth</th>
                        <th scope="col">Playing role</th>
                        <th scope="col">Batting / bowling</th>
                        <th scope="col">Squads</th>
                        <th scope="col" class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($players as $player):
                        $age = age_from_dob($player['date_of_birth']);
                    ?>
                        <tr>
                            <td>
                                <div class="entity-cell">
                                    <span class="avatar avatar-sm avatar-amber" aria-hidden="true"><?= e(initials((string)$player['player_name'])) ?></span>
                                    <div class="cell-title">
                                        <span class="strong"><?= e($player['player_name']) ?></span>
                                        <span class="cell-sub">Player #<?= (int)$player['player_id'] ?></span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <?= e(format_date($player['date_of_birth'])) ?>
                                <?php if ($age !== null): ?><span class="cell-sub block"><?= $age ?> years old</span><?php endif; ?>
                            </td>
                            <td><span class="pill pill-soft"><?= e($player['playing_role']) ?></span></td>
                            <td>
                                <?= e($player['batting_style']) ?>
                                <span class="cell-sub block"><?= $player['bowling_style'] ? e($player['bowling_style']) : 'Does not bowl / not recorded' ?></span>
                            </td>
                            <td>
                                <span class="pill pill-soft"><?= (int)$player['entry_count'] ?> <?= (int)$player['entry_count'] === 1 ? 'entry' : 'entries' ?></span>
                                <?php if ((int)$player['captain_count'] > 0): ?>
                                    <span class="captain-badge small"><?= icon('star', 12) ?> Captain ×<?= (int)$player['captain_count'] ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('players/edit.php?id=' . (int)$player['player_id'])) ?>" title="Edit player">
                                        <?= icon('edit', 15) ?> Edit
                                    </a>
                                    <?php if (is_admin()): ?>
                                        <form method="post" action="<?= e(url('players/delete.php')) ?>" class="inline-form"
                                              data-confirm="Delete player “<?= e($player['player_name']) ?>”? This cannot be undone.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="player_id" value="<?= (int)$player['player_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft" title="Delete player">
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
            <span>Showing <?= count($players) ?> <?= count($players) === 1 ? 'player' : 'players' ?></span>
            <span class="muted"><?= icon('info', 14) ?> A player used in squads or scorecards cannot be deleted.</span>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
