<?php
/**
 * Feature 4 — Match Fixtures & Schedule list with filters and quick scoring links.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

$tournaments = $pdo->query('SELECT tournament_id, tournament_name, match_format FROM tournament ORDER BY start_date DESC, tournament_id DESC')->fetchAll();
$venues = $pdo->query('SELECT venue_id, venue_name, city FROM venue ORDER BY venue_name ASC')->fetchAll();

$filterTournament = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT) ?: null;
$filterVenue = filter_input(INPUT_GET, 'venue_id', FILTER_VALIDATE_INT) ?: null;
$filterStatus = strtoupper(trim((string)($_GET['status'] ?? '')));
if ($filterStatus !== '' && !in_array($filterStatus, match_statuses(), true)) {
    $filterStatus = '';
}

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

$sql = 'SELECT m.match_id, m.match_number, m.scheduled_at, m.match_status,
               t.tournament_id, t.tournament_name, t.match_format,
               s.stage_name, s.stage_type, s.stage_order,
               g.group_name,
               v.venue_name, v.city,
               mr.result_type, mr.decision_notes, mr.winner_side_no
        FROM cricket_match m
        INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
        INNER JOIN tournament t ON t.tournament_id = s.tournament_id
        INNER JOIN venue v ON v.venue_id = m.venue_id
        LEFT JOIN tournament_group g ON g.group_id = m.group_id
        LEFT JOIN match_result mr ON mr.match_id = m.match_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY t.start_date DESC, s.stage_order ASC, m.match_number ASC, m.scheduled_at ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$matches = $stmt->fetchAll();

$matchIds = array_column($matches, 'match_id');
$sides = [];
$ksLabels = [];
if ($matchIds) {
    $ph = implode(',', array_fill(0, count($matchIds), '?'));
    $sideStmt = $pdo->prepare(
        "SELECT ms.match_id, ms.side_no, ms.entry_id, tm.team_name
         FROM match_side ms
         LEFT JOIN team_entry te ON te.entry_id = ms.entry_id
         LEFT JOIN team tm ON tm.team_id = te.team_id
         WHERE ms.match_id IN ($ph)"
    );
    $sideStmt->execute($matchIds);
    foreach ($sideStmt->fetchAll() as $s) {
        $sides[(int)$s['match_id']][(int)$s['side_no']] = $s;
    }

    $ksStmt = $pdo->prepare(
        "SELECT ks.match_id, ks.side_no, ks.qualifying_rank,
                g.group_name, sm.match_number AS src_match_no, ss.stage_name AS src_stage_name
         FROM knockout_source ks
         LEFT JOIN tournament_group g ON g.group_id = ks.source_group_id
         LEFT JOIN cricket_match sm ON sm.match_id = ks.source_match_id
         LEFT JOIN tournament_stage ss ON ss.stage_id = sm.stage_id
         WHERE ks.match_id IN ($ph)"
    );
    $ksStmt->execute($matchIds);
    foreach ($ksStmt->fetchAll() as $ks) {
        if ($ks['group_name']) {
            $ksLabels[(int)$ks['match_id']][(int)$ks['side_no']] = $ks['group_name'] . ' #' . (int)$ks['qualifying_rank'];
        } elseif ($ks['src_match_no']) {
            $ksLabels[(int)$ks['match_id']][(int)$ks['side_no']] = 'Winner: ' . $ks['src_stage_name'] . ' M' . (int)$ks['src_match_no'];
        }
    }
}

$inningsBulk = compute_innings_summaries_bulk($pdo, $matchIds);

$statusClass = static function (string $status): string {
    return strtolower(preg_replace('/[^a-z0-9]+/i', '-', $status) ?? 'unknown');
};

$pageTitle = 'Matches & Scoring';
$activeNav = 'matches';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Features 4 &amp; 5 &middot; Fixtures &amp; Scoring</span>
        <h2>Match schedule &amp; results</h2>
        <p class="page-sub"><?= count($matches) ?> <?= count($matches) === 1 ? 'fixture' : 'fixtures' ?> shown. Schedule matches, assign venues/teams, and open any fixture to enter scores.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('groups/index.php' . ($filterTournament ? '?tournament_id=' . $filterTournament : ''))) ?>"><?= icon('layers', 17) ?> Groups &amp; stages</a>
        <a class="btn btn-primary" href="<?= e(url('matches/create.php' . ($filterTournament ? '?tournament_id=' . $filterTournament : ''))) ?>"><?= icon('plus', 18) ?> Schedule fixture</a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('matches/index.php')) ?>" class="filter-form filter-form-wrap">
        <select name="tournament_id" aria-label="Filter by tournament">
            <option value="">All tournaments</option>
            <?php foreach ($tournaments as $t): ?>
                <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], $filterTournament ? (string)$filterTournament : '') ?>>
                    <?= e($t['tournament_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="venue_id" aria-label="Filter by venue">
            <option value="">All venues</option>
            <?php foreach ($venues as $v): ?>
                <option value="<?= (int)$v['venue_id'] ?>"<?= selected((string)$v['venue_id'], $filterVenue ? (string)$filterVenue : '') ?>>
                    <?= e($v['venue_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="status" aria-label="Filter by status">
            <option value="">All statuses</option>
            <?php foreach (match_statuses() as $st): ?>
                <option value="<?= e($st) ?>"<?= selected($st, $filterStatus) ?>><?= e(str_replace('_', ' ', $st)) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Filter</button>
        <?php if ($filterTournament || $filterVenue || $filterStatus !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('matches/index.php')) ?>">Clear</a>
        <?php endif; ?>
    </form>
</div>

<?php if (!$matches): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('calendar', 30) ?></span>
            <h3>No fixtures match your filter</h3>
            <p>Schedule a new fixture or clear the filters above.</p>
            <a class="btn btn-primary" href="<?= e(url('matches/create.php')) ?>"><?= icon('plus', 17) ?> Schedule fixture</a>
        </div>
    </div>
<?php else: ?>
    <div class="card table-card">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Tournament / Stage</th>
                        <th scope="col">Fixture &amp; Scores</th>
                        <th scope="col">Venue &amp; Schedule</th>
                        <th scope="col">Status &amp; Result</th>
                        <th scope="col" class="align-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($matches as $m):
                        $mid = (int)$m['match_id'];
                        $s1 = $sides[$mid][1]['team_name'] ?? null;
                        $s2 = $sides[$mid][2]['team_name'] ?? null;
                        $s1Label = $s1 ?: ($ksLabels[$mid][1] ?? 'To be decided');
                        $s2Label = $s2 ?: ($ksLabels[$mid][2] ?? 'To be decided');
                        $bothSet = $s1 !== null && $s2 !== null;

                        $scoreLines = [];
                        if (isset($inningsBulk[$mid])) {
                            foreach ($inningsBulk[$mid] as $inn) {
                                $bSide = (int)$inn['batting_side_no'];
                                $bName = $sides[$mid][$bSide]['team_name'] ?? ('Side ' . $bSide);
                                $scoreLines[] = $bName . ' ' . (int)$inn['total_runs'] . '/' . (int)$inn['wickets'] . ' (' . $inn['overs_display'] . ')';
                            }
                        }
                    ?>
                        <tr>
                            <td>
                                <div class="cell-title">
                                    <a class="table-link" href="<?= e(url('tournaments/view.php?id=' . (int)$m['tournament_id'])) ?>"><?= e($m['tournament_name']) ?></a>
                                    <span class="cell-sub"><?= e($m['stage_name']) ?> &middot; M<?= (int)$m['match_number'] ?><?= $m['group_name'] ? ' &middot; ' . e($m['group_name']) : '' ?></span>
                                </div>
                            </td>
                            <td>
                                <div class="fixture-cell">
                                    <span class="fixture-side<?= !$s1 ? ' muted' : '' ?>"><?= e($s1Label) ?></span>
                                    <span class="fixture-vs">vs</span>
                                    <span class="fixture-side<?= !$s2 ? ' muted' : '' ?>"><?= e($s2Label) ?></span>
                                </div>
                                <?php if ($scoreLines): ?>
                                    <span class="cell-sub block score-inline"><?= e(implode(' · ', $scoreLines)) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= e($m['venue_name']) ?>
                                <span class="cell-sub block"><?= e(format_datetime($m['scheduled_at'])) ?></span>
                            </td>
                            <td>
                                <span class="status-badge status-<?= e($statusClass((string)$m['match_status'])) ?>"><?= e(str_replace('_', ' ', (string)$m['match_status'])) ?></span>
                                <?php if (!empty($m['decision_notes'])): ?>
                                    <span class="cell-sub block"><?= e($m['decision_notes']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="action-group">
                                    <?php if ($bothSet): ?>
                                        <a class="btn btn-sm btn-primary" href="<?= e(url('matches/score.php?id=' . $mid)) ?>" title="Enter scores &amp; result">
                                            <?= icon('target', 14) ?> Score
                                        </a>
                                    <?php else: ?>
                                        <a class="btn btn-sm btn-ghost" href="<?= e(url('knockout/index.php?tournament_id=' . (int)$m['tournament_id'])) ?>" title="Resolve TBD teams in knockout bracket">
                                            <?= icon('git-branch', 14) ?> Bracket
                                        </a>
                                    <?php endif; ?>
                                    <a class="btn btn-sm btn-secondary" href="<?= e(url('matches/edit.php?id=' . $mid)) ?>"><?= icon('edit', 14) ?> Edit</a>
                                    <?php if (is_admin()): ?>
                                        <form method="post" action="<?= e(url('matches/delete.php')) ?>" class="inline-form"
                                              data-confirm="Delete Match <?= (int)$m['match_number'] ?> (<?= e($s1Label) ?> vs <?= e($s2Label) ?>)? Its sides, innings, scorecards, and result will be removed.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="match_id" value="<?= $mid ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft"><?= icon('trash', 14) ?></button>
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
            <span>Showing <?= count($matches) ?> <?= count($matches) === 1 ? 'fixture' : 'fixtures' ?></span>
            <span class="muted"><?= icon('info', 14) ?> Both sides must be assigned before entering innings scores.</span>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
