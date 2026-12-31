<?php
/**
 * Feature 6 — Points Table & Team Rankings.
 * Automatically reflects completed group/league match results and innings data.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

$tournaments = $pdo->query(
    'SELECT tournament_id, tournament_name, match_format, tournament_type,
            win_points, loss_points, tie_points, no_result_points, start_date, end_date
     FROM tournament ORDER BY start_date DESC, tournament_id DESC'
)->fetchAll();

$tournamentsById = [];
foreach ($tournaments as $t) {
    $tournamentsById[(int)$t['tournament_id']] = $t;
}

$selectedTid = null;
$requestedTid = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT);
if ($requestedTid && isset($tournamentsById[$requestedTid])) {
    $selectedTid = $requestedTid;
} elseif ($tournaments) {
    $selectedTid = (int)$tournaments[0]['tournament_id'];
}

$selectedTournament = $selectedTid ? $tournamentsById[$selectedTid] : null;
$tables = [];
$champion = null;

if ($selectedTid !== null) {
    $gStmt = $pdo->prepare(
        'SELECT group_id, group_name, qualifying_places
         FROM tournament_group WHERE tournament_id = ?
         ORDER BY group_name ASC'
    );
    $gStmt->execute([$selectedTid]);
    $groups = $gStmt->fetchAll();

    if ($groups) {
        foreach ($groups as $g) {
            $tables[] = [
                'title'      => (string)$g['group_name'],
                'qualifying' => (int)$g['qualifying_places'],
                'rows'       => compute_points_table($pdo, $selectedTid, (int)$g['group_id']),
            ];
        }
    } else {
        $tables[] = [
            'title'      => 'Overall Standings',
            'qualifying' => 0,
            'rows'       => compute_points_table($pdo, $selectedTid, null),
        ];
    }

    $champion = get_tournament_champion($pdo, $selectedTid);
}

$pageTitle = 'Points Table';
$activeNav = 'standings';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 6 &middot; Points Table &amp; Team Rankings</span>
        <h2>Standings &amp; Net Run Rate</h2>
        <p class="page-sub">Calculated automatically from completed matches, tournament points rules, and innings scorecards.</p>
    </div>
    <?php if ($selectedTid): ?>
        <div class="page-actions">
            <a class="btn btn-secondary" href="<?= e(url('matches/index.php?tournament_id=' . $selectedTid)) ?>"><?= icon('calendar', 17) ?> Fixtures</a>
            <a class="btn btn-primary" href="<?= e(url('knockout/index.php?tournament_id=' . $selectedTid)) ?>"><?= icon('git-branch', 17) ?> Knockout bracket</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$tournaments): ?>
    <div class="card"><div class="empty-state"><h3>No tournaments yet</h3><a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>">Create tournament</a></div></div>
<?php else: ?>
    <div class="toolbar">
        <form method="get" action="<?= e(url('standings/index.php')) ?>" class="filter-form filter-form-wide">
            <label for="tournament_id">Tournament</label>
            <select id="tournament_id" name="tournament_id">
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], (string)$selectedTid) ?>>
                        <?= e($t['tournament_name']) ?> (<?= e($t['match_format']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">View standings</button>
        </form>
        <?php if ($selectedTournament): ?>
            <div class="points-legend">
                <span class="point-badge point-win">W: <?= (int)$selectedTournament['win_points'] ?></span>
                <span class="point-badge point-tie">T: <?= (int)$selectedTournament['tie_points'] ?></span>
                <span class="point-badge point-nr">NR: <?= (int)$selectedTournament['no_result_points'] ?></span>
                <span class="point-badge point-loss">L: <?= (int)$selectedTournament['loss_points'] ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($champion): ?>
        <section class="champion-banner">
            <div class="champion-icon"><?= icon('trophy', 28) ?></div>
            <div>
                <span class="champion-kicker">Tournament Champion</span>
                <h3><?= e($champion['champion_name']) ?></h3>
                <p>Runner-up: <strong><?= e($champion['runner_name']) ?></strong><?= $champion['decision_notes'] !== '' ? ' &middot; ' . e($champion['decision_notes']) : '' ?></p>
            </div>
        </section>
    <?php endif; ?>

    <?php foreach ($tables as $tbl): ?>
        <article class="card table-card">
            <div class="card-head card-head-pad">
                <div>
                    <h3 class="card-title"><?= e($tbl['title']) ?></h3>
                    <p class="card-subtitle">
                        <?= $tbl['qualifying'] > 0 ? 'Top ' . $tbl['qualifying'] . ' qualify for knockout stage' : 'Ranked by Points, then Net Run Rate (NRR)' ?>
                    </p>
                </div>
                <span class="pill pill-soft"><?= count($tbl['rows']) ?> <?= count($tbl['rows']) === 1 ? 'team' : 'teams' ?></span>
            </div>

            <?php if (!$tbl['rows']): ?>
                <div class="empty-state compact">
                    <p>No teams registered or assigned to this group yet.</p>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table standings-table">
                        <thead>
                            <tr>
                                <th scope="col">Pos</th>
                                <th scope="col">Team</th>
                                <th scope="col" class="align-right">MP</th>
                                <th scope="col" class="align-right">W</th>
                                <th scope="col" class="align-right">L</th>
                                <th scope="col" class="align-right">T</th>
                                <th scope="col" class="align-right">NR</th>
                                <th scope="col" class="align-right">For</th>
                                <th scope="col" class="align-right">Against</th>
                                <th scope="col" class="align-right">NRR</th>
                                <th scope="col" class="align-right">Pts</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($tbl['rows'] as $row):
                                $nrrVal = (float)$row['nrr'];
                                $nrrClass = $nrrVal > 0.0005 ? 'nrr-pos' : ($nrrVal < -0.0005 ? 'nrr-neg' : 'nrr-flat');
                            ?>
                                <tr class="<?= $row['qualified'] ? 'row-qualified' : '' ?>">
                                    <td><span class="rank-pill<?= $row['qualified'] ? ' is-q' : '' ?>"><?= (int)$row['rank'] ?></span></td>
                                    <td>
                                        <div class="entity-cell">
                                            <span class="avatar avatar-sm avatar-green" aria-hidden="true"><?= e(initials($row['team_name'])) ?></span>
                                            <div class="cell-title">
                                                <span class="strong">
                                                    <?= e($row['team_name']) ?>
                                                    <?php if ($row['qualified']): ?>
                                                        <span class="q-badge" title="Currently in a qualifying position">Q</span>
                                                    <?php endif; ?>
                                                </span>
                                                <span class="cell-sub"><?= $row['department'] ? e($row['department']) : '—' ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="align-right"><?= (int)$row['played'] ?></td>
                                    <td class="align-right"><strong><?= (int)$row['won'] ?></strong></td>
                                    <td class="align-right"><?= (int)$row['lost'] ?></td>
                                    <td class="align-right"><?= (int)$row['tied'] ?></td>
                                    <td class="align-right"><?= (int)$row['no_result'] ?></td>
                                    <td class="align-right muted"><?= $row['balls_for'] > 0 ? (int)$row['runs_for'] . '/' . e($row['overs_for']) : '—' ?></td>
                                    <td class="align-right muted"><?= $row['balls_against'] > 0 ? (int)$row['runs_against'] . '/' . e($row['overs_against']) : '—' ?></td>
                                    <td class="align-right"><span class="nrr-badge <?= $nrrClass ?>"><?= e(format_nrr($nrrVal)) ?></span></td>
                                    <td class="align-right"><span class="pts-total"><?= (int)$row['points'] ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="table-foot">
                <span>NRR = (Runs Scored / Overs Faced) &minus; (Runs Conceded / Overs Bowled). All-out innings count full ball quota.</span>
            </div>
        </article>
    <?php endforeach; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
