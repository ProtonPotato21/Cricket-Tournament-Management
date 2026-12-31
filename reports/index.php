<?php
/**
 * Feature 9 — Match History & Report Generation.
 * Multi-criteria filtering (tournament, team, player, venue, status, date range),
 * multi-table SQL joins, aggregate KPI summaries, printable reports, and CSV export.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

$tournaments = $pdo->query('SELECT tournament_id, tournament_name, match_format FROM tournament ORDER BY start_date DESC, tournament_id DESC')->fetchAll();
$teams = $pdo->query('SELECT team_id, team_name FROM team ORDER BY team_name ASC')->fetchAll();
$players = $pdo->query('SELECT player_id, player_name FROM player ORDER BY player_name ASC')->fetchAll();
$venues = $pdo->query('SELECT venue_id, venue_name, city FROM venue ORDER BY venue_name ASC')->fetchAll();

$tab = trim((string)($_GET['tab'] ?? 'matches'));
if (!in_array($tab, ['matches', 'teams', 'players', 'summary'], true)) {
    $tab = 'matches';
}

$filterTournament = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT) ?: null;
$filterTeam = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT) ?: null;
$filterPlayer = filter_input(INPUT_GET, 'player_id', FILTER_VALIDATE_INT) ?: null;
$filterVenue = filter_input(INPUT_GET, 'venue_id', FILTER_VALIDATE_INT) ?: null;
$filterStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
if ($filterStatus !== '' && !in_array($filterStatus, match_statuses(), true)) {
    $filterStatus = '';
}
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
if ($dateFrom !== '' && !v_valid_date($dateFrom)) {
    $dateFrom = '';
}
$dateTo = trim((string)($_GET['date_to'] ?? ''));
if ($dateTo !== '' && !v_valid_date($dateTo)) {
    $dateTo = '';
}

$filters = [
    'tournament_id' => $filterTournament,
    'team_id'       => $filterTeam,
    'player_id'     => $filterPlayer,
    'venue_id'      => $filterVenue,
    'status'        => $filterStatus,
    'date_from'     => $dateFrom,
    'date_to'       => $dateTo,
];

$qsBase = array_filter([
    'tournament_id' => $filterTournament,
    'team_id'       => $filterTeam,
    'player_id'     => $filterPlayer,
    'venue_id'      => $filterVenue,
    'status'        => $filterStatus,
    'date_from'     => $dateFrom,
    'date_to'       => $dateTo,
], static function ($v): bool {
    return $v !== null && $v !== '';
});

// Build filtered Match History query with explicit SQL JOINs.
$where = ['1=1'];
$params = [];
if ($filterTournament) {
    $where[] = 't.tournament_id = ?';
    $params[] = $filterTournament;
}
if ($filterVenue) {
    $where[] = 'm.venue_id = ?';
    $params[] = $filterVenue;
}
if ($filterStatus !== '') {
    $where[] = 'm.match_status = ?';
    $params[] = $filterStatus;
}
if ($dateFrom !== '') {
    $where[] = 'DATE(m.scheduled_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[] = 'DATE(m.scheduled_at) <= ?';
    $params[] = $dateTo;
}
if ($filterTeam) {
    $where[] = 'EXISTS (
        SELECT 1 FROM match_side ms_t
        INNER JOIN team_entry te_t ON te_t.entry_id = ms_t.entry_id
        WHERE ms_t.match_id = m.match_id AND te_t.team_id = ?
    )';
    $params[] = $filterTeam;
}
if ($filterPlayer) {
    $where[] = '(
        EXISTS (SELECT 1 FROM match_lineup ml WHERE ml.match_id = m.match_id AND ml.player_id = ?)
        OR EXISTS (SELECT 1 FROM batting_card bc WHERE bc.match_id = m.match_id AND bc.player_id = ?)
        OR EXISTS (SELECT 1 FROM bowling_card bw WHERE bw.match_id = m.match_id AND bw.player_id = ?)
    )';
    $params[] = $filterPlayer;
    $params[] = $filterPlayer;
    $params[] = $filterPlayer;
}

$mStmt = $pdo->prepare(
    'SELECT m.match_id, m.match_number, m.scheduled_at, m.match_status,
            t.tournament_id, t.tournament_name, t.match_format,
            s.stage_name, s.stage_type,
            g.group_name,
            v.venue_id, v.venue_name, v.city,
            mr.result_type, mr.decision_method, mr.decision_notes, mr.winner_side_no
     FROM cricket_match m
     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
     INNER JOIN tournament t ON t.tournament_id = s.tournament_id
     INNER JOIN venue v ON v.venue_id = m.venue_id
     LEFT JOIN tournament_group g ON g.group_id = m.group_id
     LEFT JOIN match_result mr ON mr.match_id = m.match_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY m.scheduled_at DESC, m.match_id DESC'
);
$mStmt->execute($params);
$matchRows = $mStmt->fetchAll();

$matchIds = array_column($matchRows, 'match_id');
$sides = [];
if ($matchIds) {
    $ph = implode(',', array_fill(0, count($matchIds), '?'));
    $sdStmt = $pdo->prepare(
        "SELECT ms.match_id, ms.side_no, tm.team_name
         FROM match_side ms
         LEFT JOIN team_entry te ON te.entry_id = ms.entry_id
         LEFT JOIN team tm ON tm.team_id = te.team_id
         WHERE ms.match_id IN ($ph)"
    );
    $sdStmt->execute($matchIds);
    foreach ($sdStmt->fetchAll() as $sd) {
        $sides[(int)$sd['match_id']][(int)$sd['side_no']] = $sd['team_name'] ?? 'TBD';
    }
}
$inningsBulk = compute_innings_summaries_bulk($pdo, $matchIds);

// KPI aggregates over filtered matches.
$kpiMatches = count($matchRows);
$kpiCompleted = 0;
$kpiRuns = 0;
$kpiWickets = 0;
$kpiVenues = [];
foreach ($matchRows as $m) {
    if ($m['match_status'] === 'COMPLETED') {
        $kpiCompleted++;
    }
    $kpiVenues[(int)$m['venue_id']] = true;
    $mid = (int)$m['match_id'];
    if (isset($inningsBulk[$mid])) {
        foreach ($inningsBulk[$mid] as $inn) {
            $kpiRuns += (int)$inn['total_runs'];
            $kpiWickets += (int)$inn['wickets'];
        }
    }
}

// Compute other report tabs.
$teamReport = $tab === 'teams' ? compute_team_performance_report($pdo, $filters) : [];
$playerReport = $tab === 'players' ? compute_player_stats($pdo, $filters) : [];

$summaryRows = [];
if ($tab === 'summary') {
    $sumStmt = $pdo->prepare(
        'SELECT t.tournament_id, t.tournament_name, t.match_format, t.tournament_type, t.start_date, t.end_date,
                (SELECT COUNT(*) FROM team_entry te WHERE te.tournament_id = t.tournament_id) AS teams_count,
                (SELECT COUNT(*) FROM cricket_match m INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS matches_total,
                (SELECT COUNT(*) FROM cricket_match m INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id AND m.match_status = \'COMPLETED\') AS matches_completed,
                (SELECT COUNT(DISTINCT m.venue_id) FROM cricket_match m INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS venues_used,
                (SELECT COALESCE(SUM(bc.runs), 0) FROM batting_card bc INNER JOIN cricket_match m ON m.match_id = bc.match_id INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id)
                + (SELECT COALESCE(SUM(i.wide_runs + i.no_ball_runs + i.bye_runs + i.leg_bye_runs + i.penalty_runs), 0) FROM innings i INNER JOIN cricket_match m ON m.match_id = i.match_id INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS total_runs,
                (SELECT COALESCE(SUM(bw.wickets), 0) FROM bowling_card bw INNER JOIN cricket_match m ON m.match_id = bw.match_id INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS total_wickets
         FROM tournament t' . ($filterTournament ? ' WHERE t.tournament_id = ?' : '') . '
         ORDER BY t.start_date DESC, t.tournament_id DESC'
    );
    $sumStmt->execute($filterTournament ? [$filterTournament] : []);
    $summaryRows = $sumStmt->fetchAll();
    foreach ($summaryRows as &$sr) {
        $sr['champion'] = get_tournament_champion($pdo, (int)$sr['tournament_id']);
    }
    unset($sr);
}

$exportUrl = url('reports/export.php?' . http_build_query(array_merge($qsBase, ['tab' => $tab])));

$pageTitle = 'Match History & Reports';
$activeNav = 'reports';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 9 &middot; Match History &amp; Report Generation</span>
        <h2>Historical records &amp; SQL reports</h2>
        <p class="page-sub">Search matches across tournaments, teams, players, venues, and date ranges. Export CSV or print any report.</p>
    </div>
    <div class="page-actions no-print">
        <a class="btn btn-secondary" href="<?= e($exportUrl) ?>"><?= icon('download', 16) ?> Export CSV</a>
        <button type="button" class="btn btn-primary" data-print-report><?= icon('printer', 16) ?> Print report</button>
    </div>
</div>

<!-- Multi-criteria Filter Card -->
<form method="get" action="<?= e(url('reports/index.php')) ?>" class="card filter-panel no-print">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="form-grid form-grid-4">
        <div class="field">
            <label for="f_tournament">Tournament</label>
            <select id="f_tournament" name="tournament_id">
                <option value="">All tournaments</option>
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], $filterTournament ? (string)$filterTournament : '') ?>><?= e($t['tournament_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f_team">Team</label>
            <select id="f_team" name="team_id">
                <option value="">All teams</option>
                <?php foreach ($teams as $tm): ?>
                    <option value="<?= (int)$tm['team_id'] ?>"<?= selected((string)$tm['team_id'], $filterTeam ? (string)$filterTeam : '') ?>><?= e($tm['team_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f_player">Player</label>
            <select id="f_player" name="player_id">
                <option value="">All players</option>
                <?php foreach ($players as $p): ?>
                    <option value="<?= (int)$p['player_id'] ?>"<?= selected((string)$p['player_id'], $filterPlayer ? (string)$filterPlayer : '') ?>><?= e($p['player_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f_venue">Venue</label>
            <select id="f_venue" name="venue_id">
                <option value="">All venues</option>
                <?php foreach ($venues as $v): ?>
                    <option value="<?= (int)$v['venue_id'] ?>"<?= selected((string)$v['venue_id'], $filterVenue ? (string)$filterVenue : '') ?>><?= e($v['venue_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f_status">Status</label>
            <select id="f_status" name="status">
                <option value="">All statuses</option>
                <?php foreach (match_statuses() as $st): ?>
                    <option value="<?= e($st) ?>"<?= selected($st, $filterStatus) ?>><?= e(str_replace('_', ' ', $st)) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="f_from">Date from</label>
            <input type="date" id="f_from" name="date_from" value="<?= e($dateFrom) ?>">
        </div>
        <div class="field">
            <label for="f_to">Date to</label>
            <input type="date" id="f_to" name="date_to" value="<?= e($dateTo) ?>">
        </div>
        <div class="field field-btn-end">
            <div class="action-group">
                <button type="submit" class="btn btn-primary"><?= icon('search', 15) ?> Apply filters</button>
                <?php if ($qsBase): ?>
                    <a class="btn btn-ghost" href="<?= e(url('reports/index.php?tab=' . $tab)) ?>">Reset</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</form>

<!-- Filtered KPI Summary -->
<section class="stat-grid">
    <article class="stat-card stat-green">
        <div class="stat-icon"><?= icon('calendar', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Filtered Matches</span>
            <span class="stat-value"><?= $kpiMatches ?></span>
            <span class="stat-note"><?= $kpiCompleted ?> completed</span>
        </div>
    </article>
    <article class="stat-card stat-amber">
        <div class="stat-icon"><?= icon('award', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Total Runs</span>
            <span class="stat-value"><?= number_format($kpiRuns) ?></span>
            <span class="stat-note">From recorded innings</span>
        </div>
    </article>
    <article class="stat-card stat-violet">
        <div class="stat-icon"><?= icon('target', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Total Wickets</span>
            <span class="stat-value"><?= number_format($kpiWickets) ?></span>
            <span class="stat-note">Across filtered fixtures</span>
        </div>
    </article>
    <article class="stat-card stat-blue">
        <div class="stat-icon"><?= icon('map-pin', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Venues Used</span>
            <span class="stat-value"><?= count($kpiVenues) ?></span>
            <span class="stat-note">Distinct cricket grounds</span>
        </div>
    </article>
</section>

<!-- Report Tabs -->
<nav class="report-tabs no-print" aria-label="Report type">
    <?php
    $tabItems = [
        'matches' => ['label' => 'Match History', 'icon' => 'calendar'],
        'teams'   => ['label' => 'Team Performance', 'icon' => 'users'],
        'players' => ['label' => 'Player Statistics', 'icon' => 'award'],
        'summary' => ['label' => 'Tournament Summary', 'icon' => 'trophy'],
    ];
    foreach ($tabItems as $key => $info):
        $tabUrl = url('reports/index.php?' . http_build_query(array_merge($qsBase, ['tab' => $key])));
    ?>
        <a class="report-tab<?= $tab === $key ? ' active' : '' ?>" href="<?= e($tabUrl) ?>">
            <?= icon($info['icon'], 16) ?> <?= e($info['label']) ?>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($tab === 'matches'): ?>
    <article class="card table-card">
        <div class="card-head card-head-pad">
            <div>
                <h3 class="card-title">Match history report</h3>
                <p class="card-subtitle">Joined across tournament, stage, group, venue, match sides, innings, and results</p>
            </div>
            <span class="pill pill-soft"><?= count($matchRows) ?> rows</span>
        </div>
        <?php if (!$matchRows): ?>
            <div class="empty-state compact"><p>No matches found for the selected criteria.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Tournament / Stage</th>
                            <th>Match &amp; Scores</th>
                            <th>Venue</th>
                            <th>Status</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($matchRows as $m):
                            $mid = (int)$m['match_id'];
                            $s1 = $sides[$mid][1] ?? 'TBD';
                            $s2 = $sides[$mid][2] ?? 'TBD';
                            $scoreParts = [];
                            if (isset($inningsBulk[$mid])) {
                                foreach ($inningsBulk[$mid] as $inn) {
                                    $bs = (int)$inn['batting_side_no'];
                                    $scoreParts[] = ($sides[$mid][$bs] ?? ('Side ' . $bs)) . ' ' . (int)$inn['total_runs'] . '/' . (int)$inn['wickets'] . ' (' . $inn['overs_display'] . ')';
                                }
                            }
                        ?>
                            <tr>
                                <td><?= e(format_date($m['scheduled_at'])) ?></td>
                                <td>
                                    <div class="cell-title">
                                        <strong><?= e($m['tournament_name']) ?></strong>
                                        <span class="cell-sub"><?= e($m['stage_name']) ?> M<?= (int)$m['match_number'] ?><?= $m['group_name'] ? ' · ' . e($m['group_name']) : '' ?></span>
                                    </div>
                                </td>
                                <td>
                                    <a class="table-link" href="<?= e(url('matches/score.php?id=' . $mid)) ?>"><?= e($s1) ?> vs <?= e($s2) ?></a>
                                    <?php if ($scoreParts): ?><span class="cell-sub block score-inline"><?= e(implode(' · ', $scoreParts)) ?></span><?php endif; ?>
                                </td>
                                <td><?= e($m['venue_name']) ?><span class="cell-sub block"><?= e($m['city']) ?></span></td>
                                <td><span class="status-badge status-<?= e(strtolower(str_replace('_', '-', (string)$m['match_status']))) ?>"><?= e(str_replace('_', ' ', (string)$m['match_status'])) ?></span></td>
                                <td><?= $m['decision_notes'] ? e($m['decision_notes']) : '<span class="muted">—</span>' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>

<?php elseif ($tab === 'teams'): ?>
    <article class="card table-card">
        <div class="card-head card-head-pad">
            <div>
                <h3 class="card-title">Team performance report</h3>
                <p class="card-subtitle">Aggregated match record, win %, runs scored/conceded, and wickets taken across filtered matches</p>
            </div>
            <span class="pill pill-soft"><?= count($teamReport) ?> teams</span>
        </div>
        <?php if (!$teamReport): ?>
            <div class="empty-state compact"><p>No team performance data matches the current filters.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Team</th>
                            <th class="align-right">Matches</th>
                            <th class="align-right">W</th>
                            <th class="align-right">L</th>
                            <th class="align-right">T</th>
                            <th class="align-right">NR</th>
                            <th class="align-right">Win %</th>
                            <th class="align-right">Runs For</th>
                            <th class="align-right">Runs Against</th>
                            <th class="align-right">Wkts Taken</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($teamReport as $tr): ?>
                            <tr>
                                <td><strong><?= e($tr['team_name']) ?></strong><span class="cell-sub block"><?= $tr['department'] ? e($tr['department']) : '—' ?></span></td>
                                <td class="align-right"><?= (int)$tr['matches'] ?></td>
                                <td class="align-right"><strong><?= (int)$tr['won'] ?></strong></td>
                                <td class="align-right"><?= (int)$tr['lost'] ?></td>
                                <td class="align-right"><?= (int)$tr['tied'] ?></td>
                                <td class="align-right"><?= (int)$tr['no_result'] ?></td>
                                <td class="align-right"><?= number_format((float)$tr['win_pct'], 1) ?>%</td>
                                <td class="align-right"><?= (int)$tr['runs_scored'] ?></td>
                                <td class="align-right"><?= (int)$tr['runs_allowed'] ?></td>
                                <td class="align-right"><?= (int)$tr['wickets_taken'] ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>

<?php elseif ($tab === 'players'): ?>
    <article class="card table-card">
        <div class="card-head card-head-pad">
            <div>
                <h3 class="card-title">Player statistics report</h3>
                <p class="card-subtitle">Combined batting &amp; bowling aggregates over filtered tournaments, teams, venues, and dates</p>
            </div>
            <span class="pill pill-soft"><?= count($playerReport) ?> players</span>
        </div>
        <?php if (!$playerReport): ?>
            <div class="empty-state compact"><p>No player statistics match the current filters.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Player</th>
                            <th class="align-right">Mat</th>
                            <th class="align-right">Runs</th>
                            <th class="align-right">Bat Avg</th>
                            <th class="align-right">SR</th>
                            <th class="align-right">4s/6s</th>
                            <th class="align-right">Overs</th>
                            <th class="align-right">Wkts</th>
                            <th class="align-right">Econ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($playerReport as $pr): ?>
                            <tr>
                                <td><strong><?= e($pr['player_name']) ?></strong><span class="cell-sub block"><?= e($pr['playing_role']) ?></span></td>
                                <td class="align-right"><?= (int)$pr['matches_played'] ?></td>
                                <td class="align-right"><strong><?= (int)$pr['runs'] ?></strong></td>
                                <td class="align-right"><?= $pr['batting_avg'] !== null ? number_format((float)$pr['batting_avg'], 2) : '—' ?></td>
                                <td class="align-right"><?= $pr['strike_rate'] !== null ? number_format((float)$pr['strike_rate'], 1) : '—' ?></td>
                                <td class="align-right"><?= (int)$pr['fours'] ?> / <?= (int)$pr['sixes'] ?></td>
                                <td class="align-right"><?= e($pr['overs_display']) ?></td>
                                <td class="align-right"><strong><?= (int)$pr['wickets'] ?></strong></td>
                                <td class="align-right"><?= $pr['economy'] !== null ? number_format((float)$pr['economy'], 2) : '—' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>

<?php else: ?>
    <article class="card table-card">
        <div class="card-head card-head-pad">
            <div>
                <h3 class="card-title">Tournament summary report</h3>
                <p class="card-subtitle">High-level aggregate metrics per tournament including champion &amp; runner-up</p>
            </div>
            <span class="pill pill-soft"><?= count($summaryRows) ?> tournaments</span>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tournament</th>
                        <th>Dates</th>
                        <th class="align-right">Teams</th>
                        <th class="align-right">Matches</th>
                        <th class="align-right">Venues</th>
                        <th class="align-right">Runs</th>
                        <th class="align-right">Wkts</th>
                        <th>Champion / Runner-up</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($summaryRows as $sr): ?>
                        <tr>
                            <td>
                                <a class="table-link" href="<?= e(url('tournaments/view.php?id=' . (int)$sr['tournament_id'])) ?>"><?= e($sr['tournament_name']) ?></a>
                                <span class="cell-sub block"><?= e($sr['match_format']) ?> &middot; <?= e($sr['tournament_type']) ?></span>
                            </td>
                            <td><?= e(format_date($sr['start_date'])) ?> – <?= e(format_date($sr['end_date'])) ?></td>
                            <td class="align-right"><?= (int)$sr['teams_count'] ?></td>
                            <td class="align-right"><?= (int)$sr['matches_completed'] ?> / <?= (int)$sr['matches_total'] ?></td>
                            <td class="align-right"><?= (int)$sr['venues_used'] ?></td>
                            <td class="align-right"><?= number_format((int)$sr['total_runs']) ?></td>
                            <td class="align-right"><?= number_format((int)$sr['total_wickets']) ?></td>
                            <td>
                                <?php if ($sr['champion']): ?>
                                    <strong><?= e($sr['champion']['champion_name']) ?></strong>
                                    <span class="cell-sub block">Runner-up: <?= e($sr['champion']['runner_name']) ?></span>
                                <?php else: ?>
                                    <span class="muted">In progress</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </article>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
