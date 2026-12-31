<?php
/**
 * Feature 5 — Match Scoring & Result Management.
 * Manages INNINGS, BATTING_CARD, BOWLING_CARD, MATCH_LINEUP, and MATCH_RESULT.
 * Auto-determines the winner when finalizing scores; results immediately feed
 * Points Table (Feature 6), Player Stats (Feature 7), and Knockout (Feature 8).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

$matchId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$matchId || $matchId < 1) {
    flash('error', 'Invalid match selected.');
    redirect('matches/index.php');
}

$mStmt = $pdo->prepare(
    'SELECT m.*, s.stage_name, s.stage_type, s.tournament_id,
            t.tournament_name, t.match_format, t.default_ball_limit,
            g.group_name,
            v.venue_name, v.city
     FROM cricket_match m
     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
     INNER JOIN tournament t ON t.tournament_id = s.tournament_id
     INNER JOIN venue v ON v.venue_id = m.venue_id
     LEFT JOIN tournament_group g ON g.group_id = m.group_id
     WHERE m.match_id = ? LIMIT 1'
);
$mStmt->execute([$matchId]);
$match = $mStmt->fetch();

if (!$match) {
    flash('error', 'Match not found.');
    redirect('matches/index.php');
}

$tid = (int)$match['tournament_id'];
$backUrl = 'matches/score.php?id=' . $matchId;

// Load both sides.
$sideStmt = $pdo->prepare(
    'SELECT ms.side_no, ms.entry_id, tm.team_id, tm.team_name
     FROM match_side ms
     LEFT JOIN team_entry te ON te.entry_id = ms.entry_id
     LEFT JOIN team tm ON tm.team_id = te.team_id
     WHERE ms.match_id = ?
     ORDER BY ms.side_no ASC'
);
$sideStmt->execute([$matchId]);
$sides = [];
foreach ($sideStmt->fetchAll() as $s) {
    $sides[(int)$s['side_no']] = $s;
}

$side1Entry = isset($sides[1]['entry_id']) ? (int)$sides[1]['entry_id'] : 0;
$side2Entry = isset($sides[2]['entry_id']) ? (int)$sides[2]['entry_id'] : 0;
if (!$side1Entry || !$side2Entry) {
    flash('error', 'Both participating teams must be assigned to this fixture before entering scores.');
    redirect('matches/edit.php?id=' . $matchId);
}

// Helper to fetch players in a team_entry squad.
$loadSquad = static function (PDO $pdo, int $entryId): array {
    $st = $pdo->prepare(
        'SELECT p.player_id, p.player_name, p.playing_role, sm.jersey_number, sm.is_captain
         FROM squad_member sm
         INNER JOIN player p ON p.player_id = sm.player_id
         WHERE sm.entry_id = ?
         ORDER BY sm.is_captain DESC, p.player_name ASC'
    );
    $st->execute([$entryId]);
    return $st->fetchAll();
};

$squads = [
    1 => $loadSquad($pdo, $side1Entry),
    2 => $loadSquad($pdo, $side2Entry),
];
$allPlayers = $pdo->query('SELECT player_id, player_name, playing_role FROM player ORDER BY player_name ASC')->fetchAll();

// Handle POST scoring mutations.
if (is_post()) {
    if (!csrf_verify()) {
        flash('error', 'Your session security token was invalid. Please try again.');
        redirect($backUrl);
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'save_innings') {
            [$vals, $clean, $errs] = validate_innings($_POST);
            if ($errs) {
                flash('error', implode(' ', array_values($errs)));
            } else {
                $pdo->beginTransaction();
                $inningsNo = $clean['innings_no'];
                $batSide = $clean['batting_side_no'];
                $otherInnings = $inningsNo === 1 ? 2 : 1;
                $otherSide = $batSide === 1 ? 2 : 1;

                // Ensure the two innings never share the same batting_side_no (UK match_id, batting_side_no).
                $otherStmt = $pdo->prepare('SELECT batting_side_no FROM innings WHERE match_id = ? AND innings_no = ? LIMIT 1');
                $otherStmt->execute([$matchId, $otherInnings]);
                $otherExisting = $otherStmt->fetchColumn();
                if ($otherExisting !== false && (int)$otherExisting === $batSide) {
                    $flip = $pdo->prepare('UPDATE innings SET batting_side_no = ? WHERE match_id = ? AND innings_no = ?');
                    $flip->execute([$otherSide, $matchId, $otherInnings]);
                }

                $upsert = $pdo->prepare(
                    'INSERT INTO innings
                     (match_id, innings_no, batting_side_no, ball_limit, wide_runs, no_ball_runs, bye_runs, leg_bye_runs, penalty_runs, all_out, innings_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE
                       batting_side_no = VALUES(batting_side_no),
                       ball_limit = VALUES(ball_limit),
                       wide_runs = VALUES(wide_runs),
                       no_ball_runs = VALUES(no_ball_runs),
                       bye_runs = VALUES(bye_runs),
                       leg_bye_runs = VALUES(leg_bye_runs),
                       penalty_runs = VALUES(penalty_runs),
                       all_out = VALUES(all_out),
                       innings_status = VALUES(innings_status)'
                );
                $upsert->execute([
                    $matchId,
                    $inningsNo,
                    $batSide,
                    $clean['ball_limit'],
                    $clean['wide_runs'],
                    $clean['no_ball_runs'],
                    $clean['bye_runs'],
                    $clean['leg_bye_runs'],
                    $clean['penalty_runs'],
                    $clean['all_out'],
                    $clean['innings_status'],
                ]);

                if ($match['match_status'] === 'SCHEDULED') {
                    $stUpd = $pdo->prepare('UPDATE cricket_match SET match_status = \'IN_PROGRESS\' WHERE match_id = ?');
                    $stUpd->execute([$matchId]);
                }
                $pdo->commit();
                flash('success', 'Innings ' . $inningsNo . ' details & extras saved.');
            }
        } elseif ($action === 'save_batting') {
            [$vals, $clean, $errs] = validate_batting_entry($_POST);
            if ($errs) {
                flash('error', implode(' ', array_values($errs)));
            } else {
                // Ensure parent innings exists.
                $innCheck = $pdo->prepare('SELECT innings_no FROM innings WHERE match_id = ? AND innings_no = ? LIMIT 1');
                $innCheck->execute([$matchId, $clean['innings_no']]);
                if (!$innCheck->fetch()) {
                    flash('error', 'Save Innings ' . $clean['innings_no'] . ' details first before adding batters.');
                } else {
                    // Check batting_position collision for another player.
                    $posChk = $pdo->prepare(
                        'SELECT player_id FROM batting_card WHERE match_id = ? AND innings_no = ? AND batting_position = ? AND player_id <> ? LIMIT 1'
                    );
                    $posChk->execute([$matchId, $clean['innings_no'], $clean['batting_position'], $clean['player_id']]);
                    if ($posChk->fetch()) {
                        flash('error', 'Batting position #' . $clean['batting_position'] . ' is already assigned to another batter in Innings ' . $clean['innings_no'] . '.');
                    } else {
                        $upsert = $pdo->prepare(
                            'INSERT INTO batting_card
                             (match_id, innings_no, player_id, batting_position, runs, balls_faced, fours, sixes, dismissal_type)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE
                               batting_position = VALUES(batting_position),
                               runs = VALUES(runs),
                               balls_faced = VALUES(balls_faced),
                               fours = VALUES(fours),
                               sixes = VALUES(sixes),
                               dismissal_type = VALUES(dismissal_type)'
                        );
                        $upsert->execute([
                            $matchId,
                            $clean['innings_no'],
                            $clean['player_id'],
                            $clean['batting_position'],
                            $clean['runs'],
                            $clean['balls_faced'],
                            $clean['fours'],
                            $clean['sixes'],
                            $clean['dismissal_type'],
                        ]);
                        flash('success', 'Batting entry saved for Innings ' . $clean['innings_no'] . '.');
                    }
                }
            }
        } elseif ($action === 'delete_batting') {
            $innNo = v_int($_POST['innings_no'] ?? '', 1, 2);
            $pid = v_int($_POST['player_id'] ?? '', 1, 4294967295);
            if ($innNo !== null && $pid !== null) {
                $del = $pdo->prepare('DELETE FROM batting_card WHERE match_id = ? AND innings_no = ? AND player_id = ?');
                $del->execute([$matchId, $innNo, $pid]);
                flash('success', 'Batter removed from Innings ' . $innNo . '.');
            }
        } elseif ($action === 'save_bowling') {
            [$vals, $clean, $errs] = validate_bowling_entry($_POST);
            if ($errs) {
                flash('error', implode(' ', array_values($errs)));
            } else {
                $innCheck = $pdo->prepare('SELECT innings_no FROM innings WHERE match_id = ? AND innings_no = ? LIMIT 1');
                $innCheck->execute([$matchId, $clean['innings_no']]);
                if (!$innCheck->fetch()) {
                    flash('error', 'Save Innings ' . $clean['innings_no'] . ' details first before adding bowlers.');
                } else {
                    $upsert = $pdo->prepare(
                        'INSERT INTO bowling_card (match_id, innings_no, player_id, legal_balls, runs_conceded, wickets)
                         VALUES (?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE
                           legal_balls = VALUES(legal_balls),
                           runs_conceded = VALUES(runs_conceded),
                           wickets = VALUES(wickets)'
                    );
                    $upsert->execute([
                        $matchId,
                        $clean['innings_no'],
                        $clean['player_id'],
                        $clean['legal_balls'],
                        $clean['runs_conceded'],
                        $clean['wickets'],
                    ]);
                    flash('success', 'Bowling figure saved for Innings ' . $clean['innings_no'] . '.');
                }
            }
        } elseif ($action === 'delete_bowling') {
            $innNo = v_int($_POST['innings_no'] ?? '', 1, 2);
            $pid = v_int($_POST['player_id'] ?? '', 1, 4294967295);
            if ($innNo !== null && $pid !== null) {
                $del = $pdo->prepare('DELETE FROM bowling_card WHERE match_id = ? AND innings_no = ? AND player_id = ?');
                $del->execute([$matchId, $innNo, $pid]);
                flash('success', 'Bowler removed from Innings ' . $innNo . '.');
            }
        } elseif ($action === 'import_lineup') {
            $pdo->beginTransaction();
            $ins = $pdo->prepare('INSERT IGNORE INTO match_lineup (match_id, player_id, entry_id) VALUES (?, ?, ?)');
            $added = 0;
            foreach ([1 => $side1Entry, 2 => $side2Entry] as $sideNo => $entryId) {
                foreach ($squads[$sideNo] as $p) {
                    $ins->execute([$matchId, (int)$p['player_id'], $entryId]);
                    $added += $ins->rowCount();
                }
            }
            $pdo->commit();
            flash('success', $added . ' player(s) imported from team squads into the match lineup.');
        } elseif ($action === 'auto_finalize') {
            $summaries = compute_match_innings_summary($pdo, $matchId);
            if (!isset($summaries[1], $summaries[2])) {
                flash('error', 'Both innings must be created before auto-determining the winner.');
            } else {
                $inn1 = $summaries[1];
                $inn2 = $summaries[2];
                $r1 = (int)$inn1['total_runs'];
                $r2 = (int)$inn2['total_runs'];
                $bSide1 = (int)$inn1['batting_side_no'];
                $bSide2 = (int)$inn2['batting_side_no'];
                $name1 = (string)($sides[$bSide1]['team_name'] ?? 'Side ' . $bSide1);
                $name2 = (string)($sides[$bSide2]['team_name'] ?? 'Side ' . $bSide2);

                if ($r1 > $r2) {
                    $winnerSide = $bSide1;
                    $resultType = 'WIN';
                    $method = 'BY_RUNS';
                    $diff = $r1 - $r2;
                    $notes = $name1 . ' won by ' . $diff . ' ' . ($diff === 1 ? 'run' : 'runs');
                } elseif ($r2 > $r1) {
                    $winnerSide = $bSide2;
                    $resultType = 'WIN';
                    $method = 'BY_WICKETS';
                    $teamSize = max(count($squads[$bSide2]), (int)$inn2['bat_entries'], 2);
                    $maxWkts = $teamSize >= 10 ? 10 : max(1, $teamSize);
                    $remWkts = max(1, $maxWkts - (int)$inn2['wickets']);
                    $notes = $name2 . ' won by ' . $remWkts . ' ' . ($remWkts === 1 ? 'wicket' : 'wickets');
                } else {
                    $winnerSide = null;
                    $resultType = 'TIE';
                    $method = 'SCORES_LEVEL';
                    $notes = 'Match tied (both teams scored ' . $r1 . ' runs)';
                }

                $pdo->beginTransaction();
                $resStmt = $pdo->prepare(
                    'INSERT INTO match_result (match_id, winner_side_no, result_type, decision_method, decision_notes, finalized_at)
                     VALUES (?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE
                       winner_side_no = VALUES(winner_side_no),
                       result_type = VALUES(result_type),
                       decision_method = VALUES(decision_method),
                       decision_notes = VALUES(decision_notes),
                       finalized_at = NOW()'
                );
                $resStmt->execute([$matchId, $winnerSide, $resultType, $method, $notes]);

                $pdo->prepare('UPDATE innings SET innings_status = \'COMPLETED\' WHERE match_id = ?')->execute([$matchId]);
                $pdo->prepare('UPDATE cricket_match SET match_status = \'COMPLETED\' WHERE match_id = ?')->execute([$matchId]);
                $pdo->commit();

                flash('success', 'Match finalized! Result: ' . $notes . '. Points table & statistics updated.');
            }
        } elseif ($action === 'save_result') {
            $resultType = strtoupper(v_str($_POST, 'result_type'));
            $method = strtoupper(v_str($_POST, 'decision_method'));
            $winnerRaw = v_str($_POST, 'winner_side_no');
            $notes = v_str($_POST, 'decision_notes');

            if (!in_array($resultType, result_types(), true)) {
                flash('error', 'Select a valid result type.');
            } elseif (!in_array($method, decision_methods(), true)) {
                flash('error', 'Select a valid decision method.');
            } else {
                $winnerSide = null;
                if ($resultType === 'WIN') {
                    $winnerSide = v_int($winnerRaw, 1, 2);
                    if ($winnerSide === null) {
                        flash('error', 'Please select the winning side for a WIN result.');
                        redirect($backUrl);
                    }
                }
                if (mb_strlen($notes) > 255) {
                    $notes = mb_substr($notes, 0, 255);
                }

                $newStatus = ($resultType === 'NO_RESULT' || $resultType === 'ABANDONED') ? $resultType : 'COMPLETED';

                $pdo->beginTransaction();
                $resStmt = $pdo->prepare(
                    'INSERT INTO match_result (match_id, winner_side_no, result_type, decision_method, decision_notes, finalized_at)
                     VALUES (?, ?, ?, ?, ?, NOW())
                     ON DUPLICATE KEY UPDATE
                       winner_side_no = VALUES(winner_side_no),
                       result_type = VALUES(result_type),
                       decision_method = VALUES(decision_method),
                       decision_notes = VALUES(decision_notes),
                       finalized_at = NOW()'
                );
                $resStmt->execute([$matchId, $winnerSide, $resultType, $method, $notes === '' ? null : $notes]);

                $pdo->prepare('UPDATE cricket_match SET match_status = ? WHERE match_id = ?')->execute([$newStatus, $matchId]);
                if ($newStatus === 'COMPLETED') {
                    $pdo->prepare('UPDATE innings SET innings_status = \'COMPLETED\' WHERE match_id = ?')->execute([$matchId]);
                }
                $pdo->commit();

                flash('success', 'Final match result saved. Standings and player statistics reflect this update.');
            }
        } elseif ($action === 'clear_result') {
            require_admin();
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM match_result WHERE match_id = ?')->execute([$matchId]);
            $pdo->prepare('UPDATE cricket_match SET match_status = \'IN_PROGRESS\' WHERE match_id = ?')->execute([$matchId]);
            $pdo->commit();
            flash('success', 'Match result cleared. Match reopened as IN PROGRESS.');
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[CricketMS] Scoring error: ' . $e->getMessage());
        flash('error', 'Could not save scoring update due to a database error.');
    }

    redirect($backUrl);
}

// Re-load current scoring state.
$summaries = compute_match_innings_summary($pdo, $matchId);

$batStmt = $pdo->prepare(
    'SELECT bc.*, p.player_name, p.playing_role
     FROM batting_card bc
     INNER JOIN player p ON p.player_id = bc.player_id
     WHERE bc.match_id = ?
     ORDER BY bc.innings_no ASC, bc.batting_position ASC'
);
$batStmt->execute([$matchId]);
$battingByInnings = [1 => [], 2 => []];
foreach ($batStmt->fetchAll() as $b) {
    $battingByInnings[(int)$b['innings_no']][] = $b;
}

$bowlStmt = $pdo->prepare(
    'SELECT bw.*, p.player_name, p.bowling_style
     FROM bowling_card bw
     INNER JOIN player p ON p.player_id = bw.player_id
     WHERE bw.match_id = ?
     ORDER BY bw.innings_no ASC, bw.wickets DESC, bw.runs_conceded ASC'
);
$bowlStmt->execute([$matchId]);
$bowlingByInnings = [1 => [], 2 => []];
foreach ($bowlStmt->fetchAll() as $bw) {
    $bowlingByInnings[(int)$bw['innings_no']][] = $bw;
}

$resStmt = $pdo->prepare('SELECT * FROM match_result WHERE match_id = ? LIMIT 1');
$resStmt->execute([$matchId]);
$matchResult = $resStmt->fetch() ?: null;

$lineupCountStmt = $pdo->prepare('SELECT COUNT(*) FROM match_lineup WHERE match_id = ?');
$lineupCountStmt->execute([$matchId]);
$lineupCount = (int)$lineupCountStmt->fetchColumn();

// Compute auto-verdict preview if both innings exist.
$autoPreview = null;
if (isset($summaries[1], $summaries[2])) {
    $r1 = (int)$summaries[1]['total_runs'];
    $r2 = (int)$summaries[2]['total_runs'];
    $bs1 = (int)$summaries[1]['batting_side_no'];
    $bs2 = (int)$summaries[2]['batting_side_no'];
    $n1 = (string)($sides[$bs1]['team_name'] ?? 'Side ' . $bs1);
    $n2 = (string)($sides[$bs2]['team_name'] ?? 'Side ' . $bs2);
    if ($r1 > $r2) {
        $autoPreview = $n1 . ' leads by ' . ($r1 - $r2) . ' run(s) (BY_RUNS)';
    } elseif ($r2 > $r1) {
        $autoPreview = $n2 . ' wins chasing (' . $r2 . ' vs ' . $r1 . ', BY_WICKETS)';
    } else {
        $autoPreview = 'Scores level at ' . $r1 . ' each (TIE)';
    }
}

$defaultBatSide = [
    1 => isset($summaries[1]) ? (int)$summaries[1]['batting_side_no'] : 1,
    2 => isset($summaries[2]) ? (int)$summaries[2]['batting_side_no'] : (isset($summaries[1]) && (int)$summaries[1]['batting_side_no'] === 1 ? 2 : 1),
];

$pageTitle = 'Match Scorecard & Scoring';
$activeNav = 'matches';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('matches/index.php?tournament_id=' . $tid)) ?>"><?= icon('arrow-left', 16) ?> Back to fixtures</a>
        <h2><?= e($sides[1]['team_name']) ?> vs <?= e($sides[2]['team_name']) ?></h2>
        <p class="page-sub">
            <?= e($match['tournament_name']) ?> &middot; <?= e($match['stage_name']) ?> M<?= (int)$match['match_number'] ?>
            <?= $match['group_name'] ? ' &middot; ' . e($match['group_name']) : '' ?>
            &middot; <?= e($match['venue_name']) ?> &middot; <?= e(format_datetime($match['scheduled_at'])) ?>
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('standings/index.php?tournament_id=' . $tid)) ?>"><?= icon('bar-chart', 16) ?> Points table</a>
        <a class="btn btn-secondary" href="<?= e(url('stats/index.php?tournament_id=' . $tid)) ?>"><?= icon('award', 16) ?> Player stats</a>
        <?php if ($match['stage_type'] === 'KNOCKOUT'): ?>
            <a class="btn btn-secondary" href="<?= e(url('knockout/index.php?tournament_id=' . $tid)) ?>"><?= icon('git-branch', 16) ?> Bracket</a>
        <?php endif; ?>
    </div>
</div>

<!-- Live Scoreboard Banner -->
<section class="scoreboard-banner">
    <div class="scoreboard-teams">
        <?php foreach ([1, 2] as $iNo):
            $sData = $summaries[$iNo] ?? null;
            $sideNo = $defaultBatSide[$iNo];
            $teamLabel = (string)($sides[$sideNo]['team_name'] ?? 'Side ' . $sideNo);
            $isWinner = $matchResult && (int)$matchResult['winner_side_no'] === $sideNo;
        ?>
            <div class="score-tile<?= $isWinner ? ' is-winner' : '' ?>">
                <span class="score-innings-tag">Innings <?= $iNo ?><?= $isWinner ? ' &middot; Winner' : '' ?></span>
                <strong class="score-team-name"><?= e($teamLabel) ?></strong>
                <?php if ($sData): ?>
                    <div class="score-digits">
                        <?= (int)$sData['total_runs'] ?><span>/<?= (int)$sData['wickets'] ?></span>
                    </div>
                    <div class="score-meta">
                        <?= e($sData['overs_display']) ?> ov &middot; Extras <?= (int)$sData['extras'] ?>
                        <?= (int)$sData['all_out'] === 1 ? ' &middot; <strong>All out</strong>' : '' ?>
                    </div>
                <?php else: ?>
                    <div class="score-digits muted">—</div>
                    <div class="score-meta">Not started yet</div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="scoreboard-status">
        <span class="status-badge status-<?= e(strtolower(str_replace('_', '-', (string)$match['match_status']))) ?>">
            <?= e(str_replace('_', ' ', (string)$match['match_status'])) ?>
        </span>
        <?php if ($matchResult): ?>
            <p class="scoreboard-verdict"><?= e($matchResult['decision_notes'] ?: $matchResult['result_type']) ?></p>
        <?php elseif ($autoPreview): ?>
            <p class="scoreboard-verdict muted">Preview: <?= e($autoPreview) ?></p>
        <?php else: ?>
            <p class="scoreboard-verdict muted">Enter both innings below to auto-determine the winner.</p>
        <?php endif; ?>
        <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import_lineup">
            <button type="submit" class="btn btn-sm btn-ghost-light">
                <?= icon('users', 14) ?> Sync squad lineup (<?= $lineupCount ?>)
            </button>
        </form>
    </div>
</section>

<!-- Both Innings Scoring Panels -->
<?php foreach ([1, 2] as $iNo):
    $sData = $summaries[$iNo] ?? null;
    $batSideNo = $defaultBatSide[$iNo];
    $bowlSideNo = $batSideNo === 1 ? 2 : 1;
    $batSquad = $squads[$batSideNo] ?? [];
    $bowlSquad = $squads[$bowlSideNo] ?? [];
    $batRows = $battingByInnings[$iNo];
    $bowlRows = $bowlingByInnings[$iNo];
    $nextPos = count($batRows) + 1;
?>
    <article class="card scoring-card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Innings <?= $iNo ?> &mdash; <?= e($sides[$batSideNo]['team_name']) ?> batting</h3>
                <p class="card-subtitle">
                    Bowling side: <?= e($sides[$bowlSideNo]['team_name']) ?>
                    <?php if ($sData): ?>
                        &middot; Total: <strong><?= (int)$sData['total_runs'] ?>/<?= (int)$sData['wickets'] ?></strong>
                        (<?= e($sData['overs_display']) ?> ov, RR <?= number_format((float)$sData['run_rate'], 2) ?>)
                    <?php endif; ?>
                </p>
            </div>
            <?php if ($sData): ?>
                <span class="pill <?= $sData['innings_status'] === 'COMPLETED' ? 'pill-soft' : 'pill-amber' ?>">
                    <?= e($sData['innings_status']) ?>
                </span>
            <?php endif; ?>
        </div>

        <!-- Innings Metadata & Extras -->
        <form method="post" action="<?= e(url($backUrl)) ?>" class="sub-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save_innings">
            <input type="hidden" name="innings_no" value="<?= $iNo ?>">
            <div class="form-grid form-grid-4">
                <div class="field">
                    <label>Batting side</label>
                    <select name="batting_side_no" required>
                        <option value="1"<?= selected('1', (string)$batSideNo) ?>><?= e($sides[1]['team_name']) ?></option>
                        <option value="2"<?= selected('2', (string)$batSideNo) ?>><?= e($sides[2]['team_name']) ?></option>
                    </select>
                </div>
                <div class="field">
                    <label>Ball limit</label>
                    <input type="number" name="ball_limit" min="1" max="65535" required value="<?= (int)($sData['ball_limit'] ?? $match['default_ball_limit']) ?>">
                </div>
                <div class="field">
                    <label>Status</label>
                    <select name="innings_status">
                        <?php foreach (innings_statuses() as $ist): ?>
                            <option value="<?= e($ist) ?>"<?= selected($ist, (string)($sData['innings_status'] ?? 'IN_PROGRESS')) ?>><?= e($ist) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field field-checkbox-end">
                    <label class="checkbox-inline">
                        <input type="checkbox" name="all_out" value="1"<?= checked((int)($sData['all_out'] ?? 0) === 1) ?>>
                        <span>All out <small class="muted">(NRR uses full quota)</small></span>
                    </label>
                </div>
            </div>

            <div class="extras-grid">
                <div class="field"><label>Wides</label><input type="number" name="wide_runs" min="0" value="<?= (int)($sData['wide_runs'] ?? 0) ?>"></div>
                <div class="field"><label>No balls</label><input type="number" name="no_ball_runs" min="0" value="<?= (int)($sData['no_ball_runs'] ?? 0) ?>"></div>
                <div class="field"><label>Byes</label><input type="number" name="bye_runs" min="0" value="<?= (int)($sData['bye_runs'] ?? 0) ?>"></div>
                <div class="field"><label>Leg byes</label><input type="number" name="leg_bye_runs" min="0" value="<?= (int)($sData['leg_bye_runs'] ?? 0) ?>"></div>
                <div class="field"><label>Penalties</label><input type="number" name="penalty_runs" min="0" value="<?= (int)($sData['penalty_runs'] ?? 0) ?>"></div>
                <div class="field field-btn-end">
                    <button type="submit" class="btn btn-primary btn-sm"><?= icon('check', 14) ?> Save innings <?= $iNo ?></button>
                </div>
            </div>
        </form>

        <!-- Batting Card -->
        <div class="scorecard-section">
            <h4>Batting scorecard</h4>
            <?php if ($batRows): ?>
                <div class="table-wrap">
                    <table class="data-table compact-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Batter</th>
                                <th>Dismissal</th>
                                <th class="align-right">R</th>
                                <th class="align-right">B</th>
                                <th class="align-right">4s</th>
                                <th class="align-right">6s</th>
                                <th class="align-right">SR</th>
                                <th class="align-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($batRows as $b):
                                $sr = (int)$b['balls_faced'] > 0 ? number_format(((int)$b['runs'] / (int)$b['balls_faced']) * 100, 1) : '—';
                            ?>
                                <tr>
                                    <td><?= (int)$b['batting_position'] ?></td>
                                    <td><strong><?= e($b['player_name']) ?></strong></td>
                                    <td><span class="muted"><?= e($b['dismissal_type']) ?></span></td>
                                    <td class="align-right"><strong><?= (int)$b['runs'] ?></strong></td>
                                    <td class="align-right"><?= (int)$b['balls_faced'] ?></td>
                                    <td class="align-right"><?= (int)$b['fours'] ?></td>
                                    <td class="align-right"><?= (int)$b['sixes'] ?></td>
                                    <td class="align-right"><?= $sr ?></td>
                                    <td class="align-right">
                                        <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_batting">
                                            <input type="hidden" name="innings_no" value="<?= $iNo ?>">
                                            <input type="hidden" name="player_id" value="<?= (int)$b['player_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft" title="Remove batter"><?= icon('trash', 13) ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-score-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_batting">
                <input type="hidden" name="innings_no" value="<?= $iNo ?>">
                <select name="player_id" required aria-label="Batter">
                    <option value="">Select batter…</option>
                    <?php if ($batSquad): ?>
                        <optgroup label="<?= e($sides[$batSideNo]['team_name']) ?> squad">
                            <?php foreach ($batSquad as $p): ?>
                                <option value="<?= (int)$p['player_id'] ?>"><?= e($p['player_name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <optgroup label="All players">
                        <?php foreach ($allPlayers as $p): ?>
                            <option value="<?= (int)$p['player_id'] ?>"><?= e($p['player_name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
                <input type="number" name="batting_position" min="1" value="<?= $nextPos ?>" required placeholder="Pos" title="Batting position" class="num-xs">
                <input type="number" name="runs" min="0" value="0" required placeholder="Runs" title="Runs">
                <input type="number" name="balls_faced" min="0" value="0" required placeholder="Balls" title="Balls faced">
                <input type="number" name="fours" min="0" value="0" required placeholder="4s" title="Fours" class="num-xs">
                <input type="number" name="sixes" min="0" value="0" required placeholder="6s" title="Sixes" class="num-xs">
                <select name="dismissal_type" required title="Dismissal type">
                    <?php foreach (dismissal_types() as $dt): ?>
                        <option value="<?= e($dt) ?>"><?= e($dt) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-sm btn-secondary"><?= icon('plus', 14) ?> Add/Update</button>
            </form>
        </div>

        <!-- Bowling Card -->
        <div class="scorecard-section">
            <h4>Bowling scorecard</h4>
            <?php if ($bowlRows): ?>
                <div class="table-wrap">
                    <table class="data-table compact-table">
                        <thead>
                            <tr>
                                <th>Bowler</th>
                                <th class="align-right">O</th>
                                <th class="align-right">R</th>
                                <th class="align-right">W</th>
                                <th class="align-right">Econ</th>
                                <th class="align-right">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($bowlRows as $bw):
                                $lb = (int)$bw['legal_balls'];
                                $econ = $lb > 0 ? number_format((int)$bw['runs_conceded'] / ($lb / 6.0), 2) : '—';
                            ?>
                                <tr>
                                    <td><strong><?= e($bw['player_name']) ?></strong></td>
                                    <td class="align-right"><?= e(format_overs($lb)) ?></td>
                                    <td class="align-right"><?= (int)$bw['runs_conceded'] ?></td>
                                    <td class="align-right"><strong><?= (int)$bw['wickets'] ?></strong></td>
                                    <td class="align-right"><?= $econ ?></td>
                                    <td class="align-right">
                                        <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_bowling">
                                            <input type="hidden" name="innings_no" value="<?= $iNo ?>">
                                            <input type="hidden" name="player_id" value="<?= (int)$bw['player_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft" title="Remove bowler"><?= icon('trash', 13) ?></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-score-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_bowling">
                <input type="hidden" name="innings_no" value="<?= $iNo ?>">
                <select name="player_id" required aria-label="Bowler">
                    <option value="">Select bowler…</option>
                    <?php if ($bowlSquad): ?>
                        <optgroup label="<?= e($sides[$bowlSideNo]['team_name']) ?> squad">
                            <?php foreach ($bowlSquad as $p): ?>
                                <option value="<?= (int)$p['player_id'] ?>"><?= e($p['player_name']) ?></option>
                            <?php endforeach; ?>
                        </optgroup>
                    <?php endif; ?>
                    <optgroup label="All players">
                        <?php foreach ($allPlayers as $p): ?>
                            <option value="<?= (int)$p['player_id'] ?>"><?= e($p['player_name']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select>
                <input type="text" name="overs" required placeholder="Overs (e.g. 4.2)" title="Overs notation (balls 0–5)" class="num-sm">
                <input type="number" name="runs_conceded" min="0" value="0" required placeholder="Runs" title="Runs conceded">
                <input type="number" name="wickets" min="0" max="255" value="0" required placeholder="Wkts" title="Wickets" class="num-xs">
                <button type="submit" class="btn btn-sm btn-secondary"><?= icon('plus', 14) ?> Add/Update</button>
            </form>
        </div>
    </article>
<?php endforeach; ?>

<!-- Result Finalization Card -->
<article class="card">
    <div class="card-head">
        <div>
            <h3 class="card-title">Final match result</h3>
            <p class="card-subtitle">Auto-determine winner from both innings or record a manual decision (Tie, No Result, DLS, Walkover).</p>
        </div>
        <?php if ($matchResult && is_admin()): ?>
            <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-form"
                  data-confirm="Clear the finalized result and reopen this match as IN PROGRESS?">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="clear_result">
                <button type="submit" class="btn btn-sm btn-danger-soft"><?= icon('trash', 14) ?> Clear result</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (isset($summaries[1], $summaries[2])): ?>
        <div class="auto-result-bar">
            <div>
                <strong>Automatic verdict:</strong>
                <span><?= e($autoPreview) ?></span>
            </div>
            <form method="post" action="<?= e(url($backUrl)) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="auto_finalize">
                <button type="submit" class="btn btn-primary"><?= icon('check-circle', 16) ?> Auto-determine &amp; finalize</button>
            </form>
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url($backUrl)) ?>" class="sub-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_result">
        <div class="form-grid form-grid-4">
            <div class="field">
                <label>Result type</label>
                <select name="result_type" required>
                    <?php foreach (result_types() as $rt): ?>
                        <option value="<?= e($rt) ?>"<?= selected($rt, (string)($matchResult['result_type'] ?? 'WIN')) ?>><?= e($rt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Winner side <span class="muted">(for WIN)</span></label>
                <select name="winner_side_no">
                    <option value="">None (Tie / No Result)</option>
                    <option value="1"<?= selected('1', isset($matchResult['winner_side_no']) ? (string)$matchResult['winner_side_no'] : '') ?>><?= e($sides[1]['team_name']) ?></option>
                    <option value="2"<?= selected('2', isset($matchResult['winner_side_no']) ? (string)$matchResult['winner_side_no'] : '') ?>><?= e($sides[2]['team_name']) ?></option>
                </select>
            </div>
            <div class="field">
                <label>Decision method</label>
                <select name="decision_method" required>
                    <?php foreach (decision_methods() as $dm): ?>
                        <option value="<?= e($dm) ?>"<?= selected($dm, (string)($matchResult['decision_method'] ?? 'BY_RUNS')) ?>><?= e($dm) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field">
                <label>Result summary note</label>
                <input type="text" name="decision_notes" maxlength="255" value="<?= e($matchResult['decision_notes'] ?? '') ?>" placeholder="e.g. Won by 18 runs">
            </div>
        </div>
        <div class="form-actions-left">
            <button type="submit" class="btn btn-secondary"><?= icon('check', 16) ?> Save manual result</button>
        </div>
    </form>
</article>

<?php require __DIR__ . '/../includes/footer.php'; ?>
