<?php
/**
 * Feature 1 — Tournament details, including registered teams, groups,
 * stages and fixtures (read from the full relational schema).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    flash('error', 'Invalid tournament selected.');
    redirect('tournaments/index.php');
}

$pdo = db();

$stmt = $pdo->prepare(
    'SELECT t.tournament_id, t.tournament_name, t.match_format, t.tournament_type,
            t.start_date, t.end_date, t.default_ball_limit,
            t.win_points, t.loss_points, t.tie_points, t.no_result_points,
            t.created_by, u.name AS created_by_name, u.email AS created_by_email,
            (SELECT COUNT(*) FROM team_entry te WHERE te.tournament_id = t.tournament_id) AS registered_teams,
            (SELECT COUNT(*) FROM tournament_group g WHERE g.tournament_id = t.tournament_id) AS group_count,
            (SELECT COUNT(*) FROM tournament_stage s WHERE s.tournament_id = t.tournament_id) AS stage_count,
            (SELECT COUNT(*) FROM cricket_match m
               INNER JOIN tournament_stage s2 ON s2.stage_id = m.stage_id
              WHERE s2.tournament_id = t.tournament_id) AS match_count
     FROM tournament t
     LEFT JOIN app_user u ON u.user_id = t.created_by
     WHERE t.tournament_id = ?
     LIMIT 1'
);
$stmt->execute([$id]);
$tournament = $stmt->fetch();

if (!$tournament) {
    flash('error', 'The requested tournament could not be found.');
    redirect('tournaments/index.php');
}

// Registered teams for this tournament.
$entriesStmt = $pdo->prepare(
    'SELECT te.entry_id, te.team_id, te.manager_name, te.registered_at,
            tm.team_name, tm.department,
            (SELECT COUNT(*) FROM squad_member sm WHERE sm.entry_id = te.entry_id) AS squad_size
     FROM team_entry te
     INNER JOIN team tm ON tm.team_id = te.team_id
     WHERE te.tournament_id = ?
     ORDER BY te.registered_at ASC, te.entry_id ASC'
);
$entriesStmt->execute([$id]);
$entries = $entriesStmt->fetchAll();

// Groups with their member team names.
$groupsStmt = $pdo->prepare(
    'SELECT g.group_id, g.group_name, g.qualifying_places,
            COUNT(gm.entry_id) AS team_count,
            GROUP_CONCAT(tm.team_name ORDER BY tm.team_name SEPARATOR "||") AS team_names
     FROM tournament_group g
     LEFT JOIN group_membership gm ON gm.group_id = g.group_id
     LEFT JOIN team_entry te ON te.entry_id = gm.entry_id
     LEFT JOIN team tm ON tm.team_id = te.team_id
     WHERE g.tournament_id = ?
     GROUP BY g.group_id, g.group_name, g.qualifying_places
     ORDER BY g.group_name ASC'
);
$groupsStmt->execute([$id]);
$groups = $groupsStmt->fetchAll();

// Stages with match counts.
$stagesStmt = $pdo->prepare(
    'SELECT s.stage_id, s.stage_name, s.stage_type, s.stage_order,
            (SELECT COUNT(*) FROM cricket_match m WHERE m.stage_id = s.stage_id) AS match_count
     FROM tournament_stage s
     WHERE s.tournament_id = ?
     ORDER BY s.stage_order ASC, s.stage_id ASC'
);
$stagesStmt->execute([$id]);
$stages = $stagesStmt->fetchAll();

// Fixtures.
$matchesStmt = $pdo->prepare(
    'SELECT m.match_id, m.match_number, m.scheduled_at, m.match_status,
            s.stage_name, s.stage_type, s.stage_order,
            v.venue_name, v.city,
            g.group_name,
            mr.result_type, mr.decision_method, mr.decision_notes, mr.winner_side_no
     FROM cricket_match m
     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
     INNER JOIN venue v ON v.venue_id = m.venue_id
     LEFT JOIN tournament_group g ON g.group_id = m.group_id
     LEFT JOIN match_result mr ON mr.match_id = m.match_id
     WHERE s.tournament_id = ?
     ORDER BY s.stage_order ASC, m.match_number ASC'
);
$matchesStmt->execute([$id]);
$matches = $matchesStmt->fetchAll();

// Side names for every fixture of this tournament.
$sidesStmt = $pdo->prepare(
    'SELECT ms.match_id, ms.side_no, tm.team_name
     FROM match_side ms
     INNER JOIN cricket_match m ON m.match_id = ms.match_id
     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
     LEFT JOIN team_entry te ON te.entry_id = ms.entry_id
     LEFT JOIN team tm ON tm.team_id = te.team_id
     WHERE s.tournament_id = ?
     ORDER BY ms.match_id ASC, ms.side_no ASC'
);
$sidesStmt->execute([$id]);
$sides = [];
foreach ($sidesStmt->fetchAll() as $side) {
    $sides[(int)$side['match_id']][(int)$side['side_no']] = $side['team_name'] ?? 'To be decided';
}

$statusClass = static function (string $status): string {
    return strtolower(preg_replace('/[^a-z0-9]+/i', '-', $status) ?? 'unknown');
};

$pageTitle = 'Tournament Details';
$activeNav = 'tournaments';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('tournaments/index.php')) ?>"><?= icon('arrow-left', 16) ?> All tournaments</a>
        <h2><?= e($tournament['tournament_name']) ?></h2>
        <p class="page-sub">
            <span class="format-badge"><?= e($tournament['match_format']) ?></span>
            <span class="pill pill-outline"><?= e($tournament['tournament_type']) ?></span>
            <span class="muted">Tournament #<?= (int)$tournament['tournament_id'] ?></span>
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('groups/index.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>"><?= icon('layers', 16) ?> Groups</a>
        <a class="btn btn-secondary" href="<?= e(url('standings/index.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>"><?= icon('bar-chart', 16) ?> Points table</a>
        <a class="btn btn-secondary" href="<?= e(url('stats/index.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>"><?= icon('award', 16) ?> Stats</a>
        <a class="btn btn-secondary" href="<?= e(url('knockout/index.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>"><?= icon('git-branch', 16) ?> Knockout</a>
        <a class="btn btn-secondary" href="<?= e(url('tournaments/edit.php?id=' . (int)$tournament['tournament_id'])) ?>">
            <?= icon('edit', 17) ?> Edit
        </a>
        <a class="btn btn-primary" href="<?= e(url('teams/register.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>">
            <?= icon('user-plus', 17) ?> Register team
        </a>
        <?php if (is_admin()): ?>
            <form method="post" action="<?= e(url('tournaments/delete.php')) ?>" class="inline-form"
                  data-confirm="Delete tournament “<?= e($tournament['tournament_name']) ?>”? This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="tournament_id" value="<?= (int)$tournament['tournament_id'] ?>">
                <button type="submit" class="btn btn-danger-soft"><?= icon('trash', 17) ?> Delete</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<article class="card">
    <div class="card-head">
        <div>
            <h3 class="card-title">Tournament details</h3>
            <p class="card-subtitle">Official TOURNAMENT record and points configuration</p>
        </div>
        <span class="pill pill-soft"><?= e(format_date($tournament['start_date'])) ?> – <?= e(format_date($tournament['end_date'])) ?></span>
    </div>
    <dl class="detail-grid-list">
        <div>
            <dt>Tournament name</dt>
            <dd><?= e($tournament['tournament_name']) ?></dd>
        </div>
        <div>
            <dt>Match format</dt>
            <dd><?= e($tournament['match_format']) ?></dd>
        </div>
        <div>
            <dt>Tournament type</dt>
            <dd><?= e($tournament['tournament_type']) ?></dd>
        </div>
        <div>
            <dt>Default ball limit</dt>
            <dd><?= (int)$tournament['default_ball_limit'] ?> balls <span class="muted">(per innings)</span></dd>
        </div>
        <div>
            <dt>Start date</dt>
            <dd><?= e(format_date($tournament['start_date'])) ?></dd>
        </div>
        <div>
            <dt>End date</dt>
            <dd><?= e(format_date($tournament['end_date'])) ?></dd>
        </div>
        <div>
            <dt>Win points</dt>
            <dd><span class="point-badge point-win"><?= (int)$tournament['win_points'] ?></span></dd>
        </div>
        <div>
            <dt>Loss points</dt>
            <dd><span class="point-badge point-loss"><?= (int)$tournament['loss_points'] ?></span></dd>
        </div>
        <div>
            <dt>Tie points</dt>
            <dd><span class="point-badge point-tie"><?= (int)$tournament['tie_points'] ?></span></dd>
        </div>
        <div>
            <dt>No-result points</dt>
            <dd><span class="point-badge point-nr"><?= (int)$tournament['no_result_points'] ?></span></dd>
        </div>
        <div>
            <dt>Created by</dt>
            <dd>
                <?= $tournament['created_by_name'] ? e($tournament['created_by_name']) : '<span class="muted">System (seed data)</span>' ?>
                <?php if (!empty($tournament['created_by_email'])): ?><span class="cell-sub block"><?= e($tournament['created_by_email']) ?></span><?php endif; ?>
            </dd>
        </div>
        <div>
            <dt>Structure overview</dt>
            <dd><?= (int)$tournament['registered_teams'] ?> teams &middot; <?= (int)$tournament['group_count'] ?> groups &middot; <?= (int)$tournament['stage_count'] ?> stages &middot; <?= (int)$tournament['match_count'] ?> fixtures</dd>
        </div>
    </dl>
</article>

<article class="card">
    <div class="card-head">
        <div>
            <h3 class="card-title">Registered teams</h3>
            <p class="card-subtitle">TEAM_ENTRY rows for this tournament: <?= count($entries) ?> <?= count($entries) === 1 ? 'registration' : 'registrations' ?></p>
        </div>
        <a class="text-link" href="<?= e(url('teams/register.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>">
            <?= icon('plus', 15) ?> Register a team
        </a>
    </div>

    <?php if (!$entries): ?>
        <div class="empty-state compact">
            <span class="empty-icon"><?= icon('clipboard', 26) ?></span>
            <p>No teams have been registered in this tournament yet.</p>
            <a class="btn btn-primary btn-sm" href="<?= e(url('teams/register.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>">
                <?= icon('plus', 16) ?> Register the first team
            </a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Team</th>
                        <th scope="col">Department</th>
                        <th scope="col">Manager</th>
                        <th scope="col">Registered at</th>
                        <th scope="col">Squad</th>
                        <th scope="col" class="align-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <tr>
                            <td>
                                <div class="entity-cell">
                                    <span class="avatar avatar-sm avatar-green" aria-hidden="true"><?= e(initials((string)$entry['team_name'])) ?></span>
                                    <div class="cell-title">
                                        <span class="strong"><?= e($entry['team_name']) ?></span>
                                        <span class="cell-sub">Entry #<?= (int)$entry['entry_id'] ?></span>
                                    </div>
                                </div>
                            </td>
                            <td><?= $entry['department'] ? e($entry['department']) : '<span class="muted">—</span>' ?></td>
                            <td><?= e($entry['manager_name']) ?></td>
                            <td><?= e(format_datetime($entry['registered_at'])) ?></td>
                            <td><span class="pill pill-soft"><?= (int)$entry['squad_size'] ?> <?= (int)$entry['squad_size'] === 1 ? 'player' : 'players' ?></span></td>
                            <td>
                                <div class="action-group align-right">
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('players/squad.php?entry_id=' . (int)$entry['entry_id'])) ?>">
                                        <?= icon('squad', 15) ?> View squad
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</article>

<div class="dashboard-grid">
    <article class="card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Groups</h3>
                <p class="card-subtitle">TOURNAMENT_GROUP &amp; GROUP_MEMBERSHIP</p>
            </div>
            <span class="pill pill-soft"><?= count($groups) ?></span>
        </div>
        <?php if (!$groups): ?>
            <p class="muted small-note">No groups have been configured for this tournament (for example, a straight knockout).</p>
        <?php else: ?>
            <div class="structure-list">
                <?php foreach ($groups as $group): ?>
                    <div class="structure-item">
                        <div class="structure-item-head">
                            <strong><?= e($group['group_name']) ?></strong>
                            <span class="pill pill-outline"><?= (int)$group['qualifying_places'] ?> qualify</span>
                        </div>
                        <p class="cell-sub"><?= (int)$group['team_count'] ?> <?= (int)$group['team_count'] === 1 ? 'team' : 'teams' ?></p>
                        <?php if (!empty($group['team_names'])): ?>
                            <div class="chip-row">
                                <?php foreach (explode('||', (string)$group['team_names']) as $teamName): ?>
                                    <span class="pill pill-soft"><?= e($teamName) ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>

    <article class="card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Stages</h3>
                <p class="card-subtitle">TOURNAMENT_STAGE ordered by stage_order</p>
            </div>
            <span class="pill pill-soft"><?= count($stages) ?></span>
        </div>
        <?php if (!$stages): ?>
            <p class="muted small-note">No stages have been configured for this tournament yet.</p>
        <?php else: ?>
            <ol class="stage-list">
                <?php foreach ($stages as $stage): ?>
                    <li>
                        <span class="stage-num"><?= (int)$stage['stage_order'] ?></span>
                        <div class="stage-body">
                            <strong><?= e($stage['stage_name']) ?></strong>
                            <span class="cell-sub"><?= e($stage['stage_type']) ?> &middot; <?= (int)$stage['match_count'] ?> <?= (int)$stage['match_count'] === 1 ? 'match' : 'matches' ?></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </article>
</div>

<article class="card">
    <div class="card-head">
        <div>
            <h3 class="card-title">Fixtures</h3>
            <p class="card-subtitle">CRICKET_MATCH joined with stage, venue, match sides and result</p>
        </div>
        <span class="pill pill-soft"><?= count($matches) ?> <?= count($matches) === 1 ? 'match' : 'matches' ?></span>
    </div>
    <?php if (!$matches): ?>
        <div class="empty-state compact">
            <span class="empty-icon"><?= icon('calendar', 26) ?></span>
            <p>No fixtures have been scheduled for this tournament. Fixture management is part of a later feature.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Match</th>
                        <th scope="col">Fixture</th>
                        <th scope="col">Venue</th>
                        <th scope="col">Scheduled</th>
                        <th scope="col">Status</th>
                        <th scope="col">Result</th>
                        <th scope="col" class="align-right">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($matches as $match):
                        $mid = (int)$match['match_id'];
                        $side1 = $sides[$mid][1] ?? 'To be decided';
                        $side2 = $sides[$mid][2] ?? 'To be decided';
                    ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <span class="strong"><?= e($match['stage_name']) ?></span>
                                    <span class="cell-sub">Match <?= (int)$match['match_number'] ?><?= $match['group_name'] ? ' · ' . e($match['group_name']) : '' ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="fixture-cell">
                                    <span class="fixture-side"><?= e($side1) ?></span>
                                    <span class="fixture-vs">vs</span>
                                    <span class="fixture-side"><?= e($side2) ?></span>
                                </div>
                            </td>
                            <td>
                                <?= e($match['venue_name']) ?>
                                <span class="cell-sub block"><?= e($match['city']) ?></span>
                            </td>
                            <td><?= e(format_datetime($match['scheduled_at'])) ?></td>
                            <td><span class="status-badge status-<?= e($statusClass((string)$match['match_status'])) ?>"><?= e(str_replace('_', ' ', (string)$match['match_status'])) ?></span></td>
                            <td>
                                <?php if (!empty($match['decision_notes'])): ?>
                                    <?= e($match['decision_notes']) ?>
                                <?php elseif (!empty($match['result_type'])): ?>
                                    <?= e($match['result_type']) ?>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="align-right">
                                <?php if ($side1 !== 'To be decided' && $side2 !== 'To be decided'): ?>
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('matches/score.php?id=' . $mid)) ?>"><?= icon('target', 14) ?> Score</a>
                                <?php else: ?>
                                    <a class="btn btn-sm btn-ghost" href="<?= e(url('knockout/index.php?tournament_id=' . (int)$tournament['tournament_id'])) ?>">Bracket</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</article>

<?php require __DIR__ . '/../includes/footer.php'; ?>
