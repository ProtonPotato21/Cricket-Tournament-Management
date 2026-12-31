<?php
/**
 * Feature 7 — Player Statistics & Leaderboards.
 * Displays runs, wickets, batting average, strike rate, bowling economy,
 * and top performers computed live via SQL aggregates.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

$tournaments = $pdo->query('SELECT tournament_id, tournament_name, match_format FROM tournament ORDER BY start_date DESC, tournament_id DESC')->fetchAll();
$teams = $pdo->query('SELECT team_id, team_name FROM team ORDER BY team_name ASC')->fetchAll();

$filterTournament = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT) ?: null;
$filterTeam = filter_input(INPUT_GET, 'team_id', FILTER_VALIDATE_INT) ?: null;
$filterRole = trim((string)($_GET['role'] ?? ''));
if ($filterRole !== '' && !in_array($filterRole, playing_roles(), true)) {
    $filterRole = '';
}
$search = trim((string)($_GET['search'] ?? ''));

$filters = [
    'tournament_id' => $filterTournament,
    'team_id'       => $filterTeam,
    'role'          => $filterRole,
    'search'        => $search,
];

$allStats = compute_player_stats($pdo, $filters);

// Leaderboards.
$batters = array_values(array_filter($allStats, static function (array $r): bool {
    return (int)$r['innings_batted'] > 0;
}));
usort($batters, static function (array $a, array $b): int {
    if ((int)$b['runs'] !== (int)$a['runs']) {
        return (int)$b['runs'] <=> (int)$a['runs'];
    }
    return ((float)($b['strike_rate'] ?? 0)) <=> ((float)($a['strike_rate'] ?? 0));
});

$bowlers = array_values(array_filter($allStats, static function (array $r): bool {
    return (int)$r['innings_bowled'] > 0;
}));
usort($bowlers, static function (array $a, array $b): int {
    if ((int)$b['wickets'] !== (int)$a['wickets']) {
        return (int)$b['wickets'] <=> (int)$a['wickets'];
    }
    return ((float)($a['economy'] ?? 999)) <=> ((float)($b['economy'] ?? 999));
});

$topRuns = $batters[0] ?? null;
$topWickets = $bowlers[0] ?? null;

$bestSR = null;
$bestEcon = null;
foreach ($batters as $b) {
    if ((int)$b['balls_faced'] > 0 && ($bestSR === null || (float)$b['strike_rate'] > (float)$bestSR['strike_rate'])) {
        $bestSR = $b;
    }
}
foreach ($bowlers as $bw) {
    if ((int)$bw['legal_balls'] > 0 && ($bestEcon === null || (float)$bw['economy'] < (float)$bestEcon['economy'])) {
        $bestEcon = $bw;
    }
}

$pageTitle = 'Player Statistics';
$activeNav = 'stats';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 7 &middot; Player Performance Analytics</span>
        <h2>Player statistics &amp; leaderboards</h2>
        <p class="page-sub">Aggregated runs, wickets, batting average, strike rate, and bowling economy from recorded scorecards.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('reports/index.php?tab=players' . ($filterTournament ? '&tournament_id=' . $filterTournament : ''))) ?>">
            <?= icon('file-text', 17) ?> Full stats report
        </a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('stats/index.php')) ?>" class="filter-form filter-form-wrap">
        <select name="tournament_id" aria-label="Tournament">
            <option value="">All tournaments</option>
            <?php foreach ($tournaments as $t): ?>
                <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], $filterTournament ? (string)$filterTournament : '') ?>>
                    <?= e($t['tournament_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="team_id" aria-label="Team">
            <option value="">All teams</option>
            <?php foreach ($teams as $tm): ?>
                <option value="<?= (int)$tm['team_id'] ?>"<?= selected((string)$tm['team_id'], $filterTeam ? (string)$filterTeam : '') ?>>
                    <?= e($tm['team_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="role" aria-label="Playing role">
            <option value="">All roles</option>
            <?php foreach (playing_roles() as $r): ?>
                <option value="<?= e($r) ?>"<?= selected($r, $filterRole) ?>><?= e($r) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="search" name="search" value="<?= e($search) ?>" placeholder="Player name…">
        <button type="submit" class="btn btn-secondary">Apply</button>
        <?php if ($filterTournament || $filterTeam || $filterRole !== '' || $search !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('stats/index.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>
</div>

<!-- Top Performers Cards -->
<section class="stat-grid">
    <article class="stat-card stat-amber">
        <div class="stat-icon"><?= icon('award', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Top Run Scorer</span>
            <span class="stat-value stat-value-sm"><?= $topRuns ? (int)$topRuns['runs'] . ' runs' : '—' ?></span>
            <span class="stat-note"><?= $topRuns ? e($topRuns['player_name']) . ' (' . (int)$topRuns['balls_faced'] . ' balls)' : 'No batting data yet' ?></span>
        </div>
    </article>

    <article class="stat-card stat-violet">
        <div class="stat-icon"><?= icon('target', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Top Wicket Taker</span>
            <span class="stat-value stat-value-sm"><?= $topWickets ? (int)$topWickets['wickets'] . ' wkts' : '—' ?></span>
            <span class="stat-note"><?= $topWickets ? e($topWickets['player_name']) . ' (' . e($topWickets['overs_display']) . ' ov)' : 'No bowling data yet' ?></span>
        </div>
    </article>

    <article class="stat-card stat-green">
        <div class="stat-icon"><?= icon('bar-chart', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Best Strike Rate</span>
            <span class="stat-value stat-value-sm"><?= $bestSR ? number_format((float)$bestSR['strike_rate'], 1) : '—' ?></span>
            <span class="stat-note"><?= $bestSR ? e($bestSR['player_name']) . ' (' . (int)$bestSR['runs'] . ' off ' . (int)$bestSR['balls_faced'] . ')' : 'No batting data yet' ?></span>
        </div>
    </article>

    <article class="stat-card stat-blue">
        <div class="stat-icon"><?= icon('shield', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Best Economy</span>
            <span class="stat-value stat-value-sm"><?= $bestEcon ? number_format((float)$bestEcon['economy'], 2) : '—' ?></span>
            <span class="stat-note"><?= $bestEcon ? e($bestEcon['player_name']) . ' (' . (int)$bestEcon['runs_conceded'] . '/' . e($bestEcon['overs_display']) . ' ov)' : 'No bowling data yet' ?></span>
        </div>
    </article>
</section>

<!-- Batting Leaderboard -->
<article class="card table-card">
    <div class="card-head card-head-pad">
        <div>
            <h3 class="card-title">Batting leaderboard</h3>
            <p class="card-subtitle">Sorted by total runs scored, then strike rate</p>
        </div>
        <span class="pill pill-soft"><?= count($batters) ?> <?= count($batters) === 1 ? 'batter' : 'batters' ?></span>
    </div>
    <?php if (!$batters): ?>
        <div class="empty-state compact">
            <p>No batting scorecard entries found for this filter. Record match scores to populate leaderboards.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pos</th>
                        <th>Player</th>
                        <th class="align-right">Mat</th>
                        <th class="align-right">Inn</th>
                        <th class="align-right">Runs</th>
                        <th class="align-right">Balls</th>
                        <th class="align-right">HS</th>
                        <th class="align-right">4s / 6s</th>
                        <th class="align-right">Avg</th>
                        <th class="align-right">SR</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($batters as $idx => $b): ?>
                        <tr>
                            <td><span class="rank-pill<?= $idx === 0 ? ' is-q' : '' ?>"><?= $idx + 1 ?></span></td>
                            <td>
                                <div class="cell-title">
                                    <span class="strong"><?= e($b['player_name']) ?></span>
                                    <span class="cell-sub"><?= e($b['playing_role']) ?> &middot; <?= e($b['batting_style']) ?></span>
                                </div>
                            </td>
                            <td class="align-right"><?= (int)$b['matches_played'] ?></td>
                            <td class="align-right"><?= (int)$b['innings_batted'] ?></td>
                            <td class="align-right"><strong class="pts-total"><?= (int)$b['runs'] ?></strong></td>
                            <td class="align-right"><?= (int)$b['balls_faced'] ?></td>
                            <td class="align-right"><?= (int)$b['highest_score'] ?></td>
                            <td class="align-right"><?= (int)$b['fours'] ?> / <?= (int)$b['sixes'] ?></td>
                            <td class="align-right"><?= $b['batting_avg'] !== null ? number_format((float)$b['batting_avg'], 2) : '—' ?></td>
                            <td class="align-right"><?= $b['strike_rate'] !== null ? number_format((float)$b['strike_rate'], 1) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</article>

<!-- Bowling Leaderboard -->
<article class="card table-card">
    <div class="card-head card-head-pad">
        <div>
            <h3 class="card-title">Bowling leaderboard</h3>
            <p class="card-subtitle">Sorted by total wickets taken, then economy rate</p>
        </div>
        <span class="pill pill-soft"><?= count($bowlers) ?> <?= count($bowlers) === 1 ? 'bowler' : 'bowlers' ?></span>
    </div>
    <?php if (!$bowlers): ?>
        <div class="empty-state compact">
            <p>No bowling scorecard entries found for this filter.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Pos</th>
                        <th>Player</th>
                        <th class="align-right">Mat</th>
                        <th class="align-right">Inn</th>
                        <th class="align-right">Overs</th>
                        <th class="align-right">Runs</th>
                        <th class="align-right">Wkts</th>
                        <th class="align-right">Avg</th>
                        <th class="align-right">Econ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bowlers as $idx => $bw): ?>
                        <tr>
                            <td><span class="rank-pill<?= $idx === 0 ? ' is-q' : '' ?>"><?= $idx + 1 ?></span></td>
                            <td>
                                <div class="cell-title">
                                    <span class="strong"><?= e($bw['player_name']) ?></span>
                                    <span class="cell-sub"><?= e($bw['playing_role']) ?><?= $bw['bowling_style'] ? ' &middot; ' . e($bw['bowling_style']) : '' ?></span>
                                </div>
                            </td>
                            <td class="align-right"><?= (int)$bw['matches_played'] ?></td>
                            <td class="align-right"><?= (int)$bw['innings_bowled'] ?></td>
                            <td class="align-right"><?= e($bw['overs_display']) ?></td>
                            <td class="align-right"><?= (int)$bw['runs_conceded'] ?></td>
                            <td class="align-right"><strong class="pts-total"><?= (int)$bw['wickets'] ?></strong></td>
                            <td class="align-right"><?= $bw['bowling_avg'] !== null ? number_format((float)$bw['bowling_avg'], 2) : '—' ?></td>
                            <td class="align-right"><?= $bw['economy'] !== null ? number_format((float)$bw['economy'], 2) : '—' ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</article>

<?php require __DIR__ . '/../includes/footer.php'; ?>
