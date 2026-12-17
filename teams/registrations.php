<?php
/**
 * Feature 2B — Registered teams for each tournament.
 * Reads TOURNAMENT, TEAM_ENTRY, TEAM and SQUAD_MEMBER with explicit SQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_login();

$pdo = db();
$filterId = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT);
$filterId = ($filterId && $filterId > 0) ? $filterId : null;

// Tournament list (for the filter and the grouped cards).
if ($filterId !== null) {
    $tStmt = $pdo->prepare(
        'SELECT tournament_id, tournament_name, match_format, tournament_type, start_date, end_date
         FROM tournament WHERE tournament_id = ? ORDER BY start_date DESC'
    );
    $tStmt->execute([$filterId]);
} else {
    $tStmt = $pdo->prepare(
        'SELECT tournament_id, tournament_name, match_format, tournament_type, start_date, end_date
         FROM tournament ORDER BY start_date DESC, tournament_id DESC'
    );
    $tStmt->execute();
}
$tournaments = $tStmt->fetchAll();

// All teams for the filter dropdown.
$allTournamentsStmt = $pdo->prepare(
    'SELECT tournament_id, tournament_name FROM tournament ORDER BY start_date DESC, tournament_id DESC'
);
$allTournamentsStmt->execute();
$allTournaments = $allTournamentsStmt->fetchAll();

// Registrations (optionally for one tournament).
$entrySql = 'SELECT te.entry_id, te.manager_name, te.registered_at, te.team_id, te.tournament_id,
                    tm.team_name, tm.department,
                    (SELECT COUNT(*) FROM squad_member sm WHERE sm.entry_id = te.entry_id) AS squad_size
             FROM team_entry te
             INNER JOIN team tm ON tm.team_id = te.team_id';
$entryParams = [];
if ($filterId !== null) {
    $entrySql .= ' WHERE te.tournament_id = ?';
    $entryParams[] = $filterId;
}
$entrySql .= ' ORDER BY te.registered_at ASC, te.entry_id ASC';
$eStmt = $pdo->prepare($entrySql);
$eStmt->execute($entryParams);

$entriesByTournament = [];
$totalEntries = 0;
foreach ($eStmt->fetchAll() as $entry) {
    $entriesByTournament[(int)$entry['tournament_id']][] = $entry;
    $totalEntries++;
}

$pageTitle = 'Team Registrations';
$activeNav = 'registrations';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 2B &middot; Tournament Team Registration</span>
        <h2>Registered teams by tournament</h2>
        <p class="page-sub">
            <?php if ($filterId !== null): ?>
                Showing <?= $totalEntries ?> <?= $totalEntries === 1 ? 'registration' : 'registrations' ?> for the selected tournament.
            <?php else: ?>
                <?= $totalEntries ?> <?= $totalEntries === 1 ? 'registration' : 'registrations' ?> across <?= count($tournaments) ?> <?= count($tournaments) === 1 ? 'tournament' : 'tournaments' ?>.
            <?php endif; ?>
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('teams/register.php' . ($filterId !== null ? '?tournament_id=' . $filterId : ''))) ?>">
            <?= icon('user-plus', 18) ?> Register a team
        </a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('teams/registrations.php')) ?>" class="filter-form">
        <label for="tournament_filter">Show tournament</label>
        <select id="tournament_filter" name="tournament_id">
            <option value="">All tournaments</option>
            <?php foreach ($allTournaments as $t): ?>
                <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], $filterId !== null ? (string)$filterId : '') ?>>
                    <?= e($t['tournament_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Apply</button>
        <?php if ($filterId !== null): ?>
            <a class="btn btn-ghost" href="<?= e(url('teams/registrations.php')) ?>">Show all</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!$tournaments): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('clipboard', 30) ?></span>
            <h3>No tournaments found</h3>
            <p>The selected tournament does not exist, or no tournaments have been created yet.</p>
            <div class="empty-actions">
                <a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>"><?= icon('plus', 17) ?> Create tournament</a>
                <?php if ($filterId !== null): ?>
                    <a class="btn btn-secondary" href="<?= e(url('teams/registrations.php')) ?>">Show all tournaments</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php foreach ($tournaments as $tournament):
    $tid = (int)$tournament['tournament_id'];
    $entries = $entriesByTournament[$tid] ?? [];
?>
    <article class="card registration-card">
        <div class="card-head registration-head">
            <div>
                <div class="title-with-badge">
                    <h3 class="card-title">
                        <a class="table-link" href="<?= e(url('tournaments/view.php?id=' . $tid)) ?>"><?= e($tournament['tournament_name']) ?></a>
                    </h3>
                    <span class="format-badge"><?= e($tournament['match_format']) ?></span>
                </div>
                <p class="card-subtitle"><?= e($tournament['tournament_type']) ?> &middot; <?= e(format_date($tournament['start_date'])) ?> – <?= e(format_date($tournament['end_date'])) ?></p>
            </div>
            <div class="card-head-actions">
                <span class="pill pill-soft"><?= count($entries) ?> <?= count($entries) === 1 ? 'team' : 'teams' ?></span>
                <a class="btn btn-sm btn-primary" href="<?= e(url('teams/register.php?tournament_id=' . $tid)) ?>">
                    <?= icon('plus', 15) ?> Register
                </a>
            </div>
        </div>

        <?php if (!$entries): ?>
            <div class="empty-state compact">
                <span class="empty-icon"><?= icon('users', 26) ?></span>
                <p>No teams are registered in this tournament yet.</p>
                <a class="btn btn-primary btn-sm" href="<?= e(url('teams/register.php?tournament_id=' . $tid)) ?>">
                    <?= icon('plus', 16) ?> Register the first team
                </a>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Team</th>
                            <th scope="col">Manager</th>
                            <th scope="col">Registered at</th>
                            <th scope="col">Squad</th>
                            <th scope="col" class="align-right">Actions</th>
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
                                            <span class="cell-sub"><?= $entry['department'] ? e($entry['department']) : 'No department' ?> &middot; Entry #<?= (int)$entry['entry_id'] ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e($entry['manager_name']) ?></td>
                                <td><?= e(format_datetime($entry['registered_at'])) ?></td>
                                <td><span class="pill pill-soft"><?= (int)$entry['squad_size'] ?> <?= (int)$entry['squad_size'] === 1 ? 'player' : 'players' ?></span></td>
                                <td>
                                    <div class="action-group align-right">
                                        <a class="btn btn-sm btn-secondary" href="<?= e(url('players/squad.php?entry_id=' . (int)$entry['entry_id'])) ?>">
                                            <?= icon('squad', 15) ?> Manage squad
                                        </a>
                                        <a class="btn btn-sm btn-ghost" href="<?= e(url('tournaments/view.php?id=' . $tid)) ?>">
                                            <?= icon('eye', 15) ?> Tournament
                                        </a>
                                        <?php if (is_admin()): ?>
                                            <form method="post" action="<?= e(url('teams/unregister.php')) ?>" class="inline-form"
                                                  data-confirm="Remove “<?= e($entry['team_name']) ?>” from “<?= e($tournament['tournament_name']) ?>”?<?= (int)$entry['squad_size'] > 0 ? ' Its ' . (int)$entry['squad_size'] . ' squad ' . ((int)$entry['squad_size'] === 1 ? 'member' : 'members') . ' will also be removed.' : '' ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="entry_id" value="<?= (int)$entry['entry_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger-soft" title="Remove this registration">
                                                    <?= icon('trash', 15) ?> Remove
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
        <?php endif; ?>
    </article>
<?php endforeach; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
