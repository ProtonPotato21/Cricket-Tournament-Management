<?php
/**
 * Feature 8 — Knockout Stage Management & Bracket.
 * - Identifies qualified teams from group-stage standings.
 * - Configures KNOCKOUT_SOURCE progression rules (group rank or source match winner).
 * - Auto-populates / updates knockout MATCH_SIDE slots in one transaction.
 * - Declares tournament champion and runner-up once the Final is completed.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

$tournaments = $pdo->query(
    'SELECT tournament_id, tournament_name, match_format, tournament_type, start_date, end_date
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

if (is_post()) {
    $postedTid = v_int($_POST['tournament_id'] ?? '', 1, 4294967295);
    if ($postedTid && isset($tournamentsById[$postedTid])) {
        $selectedTid = $postedTid;
    }
    $backUrl = $selectedTid ? 'knockout/index.php?tournament_id=' . $selectedTid : 'knockout/index.php';

    if (!csrf_verify()) {
        flash('error', 'Your session security token was invalid. Please try again.');
        redirect($backUrl);
    }
    if (!$selectedTid) {
        redirect('knockout/index.php');
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'auto_sync') {
            // Compute standings map per group.
            $gStmt = $pdo->prepare('SELECT group_id, group_name, qualifying_places FROM tournament_group WHERE tournament_id = ?');
            $gStmt->execute([$selectedTid]);
            $standingsMap = [];
            foreach ($gStmt->fetchAll() as $g) {
                $standingsMap[(int)$g['group_id']] = compute_points_table($pdo, $selectedTid, (int)$g['group_id']);
            }

            // Compute completed match winners map.
            $wStmt = $pdo->prepare(
                'SELECT m.match_id, mr.winner_side_no, ms.entry_id
                 FROM cricket_match m
                 INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
                 INNER JOIN match_result mr ON mr.match_id = m.match_id
                 INNER JOIN match_side ms ON ms.match_id = m.match_id AND ms.side_no = mr.winner_side_no
                 WHERE s.tournament_id = ?
                   AND m.match_status = \'COMPLETED\'
                   AND mr.result_type = \'WIN\'
                   AND ms.entry_id IS NOT NULL'
            );
            $wStmt->execute([$selectedTid]);
            $winnerMap = [];
            foreach ($wStmt->fetchAll() as $w) {
                $winnerMap[(int)$w['match_id']] = (int)$w['entry_id'];
            }

            // Load knockout_source rows for uncompleted knockout matches.
            $ksStmt = $pdo->prepare(
                'SELECT ks.match_id, ks.side_no, ks.source_group_id, ks.source_match_id, ks.qualifying_rank,
                        m.match_status
                 FROM knockout_source ks
                 INNER JOIN cricket_match m ON m.match_id = ks.match_id
                 INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
                 WHERE s.tournament_id = ?
                   AND m.match_status NOT IN (\'COMPLETED\')'
            );
            $ksStmt->execute([$selectedTid]);
            $sources = $ksStmt->fetchAll();

            $pdo->beginTransaction();
            $upd = $pdo->prepare('UPDATE match_side SET entry_id = ? WHERE match_id = ? AND side_no = ?');
            $updatedCount = 0;

            // Group updates by match to avoid uq_match_side_entry conflict.
            foreach ($sources as $src) {
                $targetEntry = null;
                if ($src['source_group_id'] !== null && $src['qualifying_rank'] !== null) {
                    $gid = (int)$src['source_group_id'];
                    $rank = (int)$src['qualifying_rank'];
                    if (isset($standingsMap[$gid][$rank - 1]) && (int)$standingsMap[$gid][$rank - 1]['played'] > 0) {
                        $targetEntry = (int)$standingsMap[$gid][$rank - 1]['entry_id'];
                    }
                } elseif ($src['source_match_id'] !== null) {
                    $smid = (int)$src['source_match_id'];
                    if (isset($winnerMap[$smid])) {
                        $targetEntry = $winnerMap[$smid];
                    }
                }

                if ($targetEntry !== null) {
                    // Check the opposite side isn't already holding the same entry_id.
                    $otherSide = (int)$src['side_no'] === 1 ? 2 : 1;
                    $otherChk = $pdo->prepare('SELECT entry_id FROM match_side WHERE match_id = ? AND side_no = ? LIMIT 1');
                    $otherChk->execute([(int)$src['match_id'], $otherSide]);
                    $otherEntry = $otherChk->fetchColumn();
                    if ($otherEntry === false || (int)$otherEntry !== $targetEntry) {
                        $upd->execute([$targetEntry, (int)$src['match_id'], (int)$src['side_no']]);
                        if ($upd->rowCount() > 0) {
                            $updatedCount++;
                        }
                    }
                }
            }
            $pdo->commit();
            flash('success', $updatedCount > 0
                ? 'Synced ' . $updatedCount . ' knockout slot(s) from group standings and completed match winners.'
                : 'Knockout bracket is already up to date (or waiting on pending match results).');
        } elseif ($action === 'set_side') {
            $matchId = v_int($_POST['match_id'] ?? '', 1, 4294967295);
            $sideNo = v_int($_POST['side_no'] ?? '', 1, 2);
            $entryRaw = v_str($_POST, 'entry_id');
            $entryId = $entryRaw === '' ? null : v_int($entryRaw, 1, 4294967295);

            if ($matchId === null || $sideNo === null) {
                flash('error', 'Invalid match or side selected.');
            } else {
                // Verify match belongs to tournament and isn't completed.
                $chk = $pdo->prepare(
                    'SELECT m.match_status FROM cricket_match m
                     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
                     WHERE m.match_id = ? AND s.tournament_id = ? LIMIT 1'
                );
                $chk->execute([$matchId, $selectedTid]);
                $st = $chk->fetchColumn();
                if ($st === false) {
                    flash('error', 'Match not found in this tournament.');
                } elseif ($st === 'COMPLETED') {
                    flash('error', 'Cannot change teams on a completed knockout match.');
                } else {
                    $otherSide = $sideNo === 1 ? 2 : 1;
                    $otherChk = $pdo->prepare('SELECT entry_id FROM match_side WHERE match_id = ? AND side_no = ? LIMIT 1');
                    $otherChk->execute([$matchId, $otherSide]);
                    $otherVal = $otherChk->fetchColumn();
                    if ($entryId !== null && $otherVal !== false && (int)$otherVal === $entryId) {
                        flash('error', 'Both sides of a match cannot be the same team.');
                    } else {
                        $upd = $pdo->prepare('UPDATE match_side SET entry_id = ? WHERE match_id = ? AND side_no = ?');
                        $upd->execute([$entryId, $matchId, $sideNo]);
                        flash('success', 'Knockout fixture side updated.');
                    }
                }
            }
        } elseif ($action === 'set_source') {
            $matchId = v_int($_POST['match_id'] ?? '', 1, 4294967295);
            $sideNo = v_int($_POST['side_no'] ?? '', 1, 2);
            $sourceType = v_str($_POST, 'source_type');

            // Target match (and any source) must belong to the selected tournament.
            $ownStmt = $pdo->prepare(
                'SELECT 1 FROM cricket_match m
                 INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
                 WHERE m.match_id = ? AND s.tournament_id = ? LIMIT 1'
            );

            if ($matchId === null || $sideNo === null) {
                flash('error', 'Invalid match or side.');
            } else {
                $ownStmt->execute([$matchId, $selectedTid]);
                if (!$ownStmt->fetch()) {
                    flash('error', 'Match not found in this tournament.');
                    $sourceType = 'invalid';
                }
            }
            if ($sourceType === 'invalid') {
                // Ownership check above already flashed the error.
            } elseif ($sourceType === 'clear') {
                $pdo->prepare('DELETE FROM knockout_source WHERE match_id = ? AND side_no = ?')->execute([$matchId, $sideNo]);
                flash('success', 'Knockout progression rule cleared.');
            } elseif ($sourceType === 'group') {
                $gid = v_int($_POST['source_group_id'] ?? '', 1, 4294967295);
                $rank = v_int($_POST['qualifying_rank'] ?? '', 1, 255);
                $grpOk = $pdo->prepare('SELECT 1 FROM tournament_group WHERE group_id = ? AND tournament_id = ? LIMIT 1');
                $grpOk->execute([$gid, $selectedTid]);
                if ($gid === null || $rank === null) {
                    flash('error', 'Select a group and qualifying rank (≥ 1).');
                } elseif (!$grpOk->fetch()) {
                    flash('error', 'Selected group does not belong to this tournament.');
                } else {
                    $upsert = $pdo->prepare(
                        'INSERT INTO knockout_source (match_id, side_no, source_group_id, source_match_id, qualifying_rank)
                         VALUES (?, ?, ?, NULL, ?)
                         ON DUPLICATE KEY UPDATE source_group_id = VALUES(source_group_id), source_match_id = NULL, qualifying_rank = VALUES(qualifying_rank)'
                    );
                    $upsert->execute([$matchId, $sideNo, $gid, $rank]);
                    flash('success', 'Group qualification source saved.');
                }
            } elseif ($sourceType === 'match') {
                $smid = v_int($_POST['source_match_id'] ?? '', 1, 4294967295);
                $ownStmt->execute([$smid, $selectedTid]);
                if ($smid === null || $smid === $matchId) {
                    flash('error', 'Select a valid earlier source match.');
                } elseif (!$ownStmt->fetch()) {
                    flash('error', 'Source match does not belong to this tournament.');
                } else {
                    $upsert = $pdo->prepare(
                        'INSERT INTO knockout_source (match_id, side_no, source_group_id, source_match_id, qualifying_rank)
                         VALUES (?, ?, NULL, ?, NULL)
                         ON DUPLICATE KEY UPDATE source_group_id = NULL, source_match_id = VALUES(source_match_id), qualifying_rank = NULL'
                    );
                    $upsert->execute([$matchId, $sideNo, $smid]);
                    flash('success', 'Match-winner progression source saved.');
                }
            }
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[CricketMS] Knockout action failed: ' . $e->getMessage());
        flash('error', ($e->errorInfo[1] ?? null) === 1062
            ? 'That qualification rank or source match is already assigned to another knockout slot.'
            : 'Database error while updating knockout stage.');
    }

    redirect($backUrl);
}

// Load data for display.
$groups = [];
$qualifiersByGroup = [];
$knockoutStages = [];
$matchesByStage = [];
$allTournamentMatches = [];
$entries = [];
$sides = [];
$sources = [];
$champion = null;

if ($selectedTid) {
    $gStmt = $pdo->prepare('SELECT group_id, group_name, qualifying_places FROM tournament_group WHERE tournament_id = ? ORDER BY group_name ASC');
    $gStmt->execute([$selectedTid]);
    $groups = $gStmt->fetchAll();

    foreach ($groups as $g) {
        $gid = (int)$g['group_id'];
        $table = compute_points_table($pdo, $selectedTid, $gid);
        $qualifiersByGroup[$gid] = array_slice($table, 0, (int)$g['qualifying_places']);
    }

    $eStmt = $pdo->prepare(
        'SELECT te.entry_id, tm.team_name FROM team_entry te
         INNER JOIN team tm ON tm.team_id = te.team_id
         WHERE te.tournament_id = ? ORDER BY tm.team_name ASC'
    );
    $eStmt->execute([$selectedTid]);
    $entries = $eStmt->fetchAll();

    $ksStageStmt = $pdo->prepare(
        'SELECT stage_id, stage_name, stage_type, stage_order
         FROM tournament_stage
         WHERE tournament_id = ? AND stage_type = \'KNOCKOUT\'
         ORDER BY stage_order ASC'
    );
    $ksStageStmt->execute([$selectedTid]);
    $knockoutStages = $ksStageStmt->fetchAll();

    $allMStmt = $pdo->prepare(
        'SELECT m.match_id, m.stage_id, m.match_number, m.scheduled_at, m.match_status,
                s.stage_name, s.stage_type, v.venue_name,
                mr.winner_side_no, mr.result_type, mr.decision_notes
         FROM cricket_match m
         INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
         INNER JOIN venue v ON v.venue_id = m.venue_id
         LEFT JOIN match_result mr ON mr.match_id = m.match_id
         WHERE s.tournament_id = ?
         ORDER BY s.stage_order ASC, m.match_number ASC'
    );
    $allMStmt->execute([$selectedTid]);
    $allTournamentMatches = $allMStmt->fetchAll();

    $allMatchIds = array_column($allTournamentMatches, 'match_id');
    foreach ($allTournamentMatches as $m) {
        if ($m['stage_type'] === 'KNOCKOUT') {
            $matchesByStage[(int)$m['stage_id']][] = $m;
        }
    }

    if ($allMatchIds) {
        $ph = implode(',', array_fill(0, count($allMatchIds), '?'));
        $sdStmt = $pdo->prepare(
            "SELECT ms.match_id, ms.side_no, ms.entry_id, tm.team_name
             FROM match_side ms
             LEFT JOIN team_entry te ON te.entry_id = ms.entry_id
             LEFT JOIN team tm ON tm.team_id = te.team_id
             WHERE ms.match_id IN ($ph)"
        );
        $sdStmt->execute($allMatchIds);
        foreach ($sdStmt->fetchAll() as $sd) {
            $sides[(int)$sd['match_id']][(int)$sd['side_no']] = $sd;
        }

        $ksStmt = $pdo->prepare(
            "SELECT ks.*, g.group_name, sm.match_number AS src_match_no, ss.stage_name AS src_stage_name
             FROM knockout_source ks
             LEFT JOIN tournament_group g ON g.group_id = ks.source_group_id
             LEFT JOIN cricket_match sm ON sm.match_id = ks.source_match_id
             LEFT JOIN tournament_stage ss ON ss.stage_id = sm.stage_id
             WHERE ks.match_id IN ($ph)"
        );
        $ksStmt->execute($allMatchIds);
        foreach ($ksStmt->fetchAll() as $k) {
            $sources[(int)$k['match_id']][(int)$k['side_no']] = $k;
        }
    }

    $inningsBulk = compute_innings_summaries_bulk($pdo, $allMatchIds);
    $champion = get_tournament_champion($pdo, $selectedTid);
}

$pageTitle = 'Knockout Stage';
$activeNav = 'knockout';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 8 &middot; Knockout Stage Management</span>
        <h2>Bracket, qualifiers &amp; champion</h2>
        <p class="page-sub">Identify qualified teams from group standings, auto-populate semifinals/finals, and crown the tournament champion.</p>
    </div>
    <?php if ($selectedTid): ?>
        <div class="page-actions">
            <form method="post" action="<?= e(url('knockout/index.php?tournament_id=' . $selectedTid)) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="tournament_id" value="<?= (int)$selectedTid ?>">
                <input type="hidden" name="action" value="auto_sync">
                <button type="submit" class="btn btn-primary"><?= icon('refresh', 16) ?> Auto-sync bracket</button>
            </form>
            <a class="btn btn-secondary" href="<?= e(url('matches/create.php?tournament_id=' . $selectedTid)) ?>"><?= icon('plus', 16) ?> Add knockout match</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$tournaments): ?>
    <div class="card"><div class="empty-state"><h3>No tournaments yet</h3><a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>">Create tournament</a></div></div>
<?php else: ?>
    <div class="toolbar">
        <form method="get" action="<?= e(url('knockout/index.php')) ?>" class="filter-form filter-form-wide">
            <label for="tournament_id">Tournament</label>
            <select id="tournament_id" name="tournament_id">
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], (string)$selectedTid) ?>>
                        <?= e($t['tournament_name']) ?> (<?= e($t['match_format']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Load bracket</button>
        </form>
        <div class="toolbar-links">
            <a class="btn btn-sm btn-ghost" href="<?= e(url('standings/index.php?tournament_id=' . $selectedTid)) ?>"><?= icon('bar-chart', 15) ?> Points table</a>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('matches/index.php?tournament_id=' . $selectedTid)) ?>"><?= icon('calendar', 15) ?> All fixtures</a>
        </div>
    </div>

    <!-- Champion & Runner-up Banner -->
    <?php if ($champion): ?>
        <section class="champion-banner champion-banner-lg">
            <div class="champion-icon"><?= icon('trophy', 34) ?></div>
            <div>
                <span class="champion-kicker">Official Tournament Champion</span>
                <h3><?= e($champion['champion_name']) ?></h3>
                <p>Runner-up: <strong><?= e($champion['runner_name']) ?></strong> &middot; <?= e($champion['stage_name']) ?>: <?= e($champion['decision_notes']) ?></p>
            </div>
        </section>
    <?php endif; ?>

    <!-- Qualified Teams from Groups -->
    <?php if ($groups): ?>
        <article class="card">
            <div class="card-head">
                <div>
                    <h3 class="card-title">Qualified teams (live from group standings)</h3>
                    <p class="card-subtitle">Top teams in each group based on <code>qualifying_places</code>, Points, and NRR.</p>
                </div>
            </div>
            <div class="qualifier-grid">
                <?php foreach ($groups as $g):
                    $gid = (int)$g['group_id'];
                    $quals = $qualifiersByGroup[$gid] ?? [];
                ?>
                    <div class="qualifier-card">
                        <div class="qualifier-head">
                            <strong><?= e($g['group_name']) ?></strong>
                            <span class="pill pill-outline">Top <?= (int)$g['qualifying_places'] ?> qualify</span>
                        </div>
                        <?php if (!$quals): ?>
                            <p class="muted small-note">No teams assigned to this group.</p>
                        <?php else: ?>
                            <ol class="qualifier-list">
                                <?php foreach ($quals as $idx => $q): ?>
                                    <li>
                                        <span class="rank-pill is-q"><?= $idx + 1 ?></span>
                                        <span class="strong"><?= e($q['team_name']) ?></span>
                                        <span class="muted"><?= (int)$q['points'] ?> pts &middot; <?= e(format_nrr((float)$q['nrr'])) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ol>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
    <?php endif; ?>

    <!-- Visual Knockout Bracket -->
    <?php if (!$knockoutStages): ?>
        <div class="card">
            <div class="empty-state">
                <span class="empty-icon"><?= icon('git-branch', 30) ?></span>
                <h3>No knockout stages configured</h3>
                <p>Add a <code>KNOCKOUT</code> stage (e.g. Semi-finals, Final) in Groups &amp; Stages to build your bracket.</p>
                <a class="btn btn-primary" href="<?= e(url('groups/index.php?tournament_id=' . $selectedTid)) ?>">Open Groups &amp; Stages</a>
            </div>
        </div>
    <?php else: ?>
        <div class="bracket-grid">
            <?php foreach ($knockoutStages as $stage):
                $sid = (int)$stage['stage_id'];
                $stageMatches = $matchesByStage[$sid] ?? [];
            ?>
                <section class="bracket-col">
                    <div class="bracket-col-head">
                        <h3><?= e($stage['stage_name']) ?></h3>
                        <span class="pill pill-amber">Stage <?= (int)$stage['stage_order'] ?></span>
                    </div>

                    <?php if (!$stageMatches): ?>
                        <div class="bracket-empty">
                            <p class="muted">No fixtures in this stage yet.</p>
                            <a class="btn btn-sm btn-secondary" href="<?= e(url('matches/create.php?tournament_id=' . $selectedTid)) ?>">Add match</a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($stageMatches as $m):
                            $mid = (int)$m['match_id'];
                            $completed = $m['match_status'] === 'COMPLETED';
                            $winSide = $m['winner_side_no'] !== null ? (int)$m['winner_side_no'] : null;
                            $bothAssigned = !empty($sides[$mid][1]['entry_id']) && !empty($sides[$mid][2]['entry_id']);
                        ?>
                            <article class="bracket-card<?= $completed ? ' is-completed' : '' ?>">
                                <div class="bracket-card-meta">
                                    <span>Match <?= (int)$m['match_number'] ?> &middot; <?= e(format_date($m['scheduled_at'])) ?></span>
                                    <span class="status-badge status-<?= e(strtolower(str_replace('_', '-', (string)$m['match_status']))) ?>"><?= e(str_replace('_', ' ', (string)$m['match_status'])) ?></span>
                                </div>

                                <?php foreach ([1, 2] as $sideNo):
                                    $sd = $sides[$mid][$sideNo] ?? null;
                                    $ks = $sources[$mid][$sideNo] ?? null;
                                    $tName = $sd['team_name'] ?? null;
                                    $srcLabel = '';
                                    if ($ks) {
                                        if (!empty($ks['group_name'])) {
                                            $srcLabel = $ks['group_name'] . ' #' . (int)$ks['qualifying_rank'];
                                        } elseif (!empty($ks['src_match_no'])) {
                                            $srcLabel = 'Winner: ' . $ks['src_stage_name'] . ' M' . (int)$ks['src_match_no'];
                                        }
                                    }
                                    $isWin = $winSide === $sideNo;
                                    $sideScore = '';
                                    if (isset($inningsBulk[$mid])) {
                                        foreach ($inningsBulk[$mid] as $inn) {
                                            if ((int)$inn['batting_side_no'] === $sideNo) {
                                                $sideScore = (int)$inn['total_runs'] . '/' . (int)$inn['wickets'] . ' (' . $inn['overs_display'] . ')';
                                            }
                                        }
                                    }
                                ?>
                                    <div class="bracket-side<?= $isWin ? ' is-winner' : '' ?>">
                                        <div>
                                            <strong class="<?= !$tName ? 'muted' : '' ?>"><?= e($tName ?: 'To be decided') ?></strong>
                                            <?php if ($srcLabel !== ''): ?>
                                                <small class="bracket-src"><?= e($srcLabel) ?></small>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($sideScore !== ''): ?>
                                            <span class="bracket-score"><?= e($sideScore) ?></span>
                                        <?php elseif ($isWin): ?>
                                            <span class="pill pill-soft">Winner</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endforeach; ?>

                                <?php if (!empty($m['decision_notes'])): ?>
                                    <p class="bracket-note"><?= e($m['decision_notes']) ?></p>
                                <?php endif; ?>

                                <div class="bracket-card-foot">
                                    <span class="muted"><?= e($m['venue_name']) ?></span>
                                    <div class="action-group">
                                        <?php if ($bothAssigned): ?>
                                            <a class="btn btn-sm btn-primary" href="<?= e(url('matches/score.php?id=' . $mid)) ?>"><?= icon('target', 14) ?> <?= $completed ? 'Scorecard' : 'Score' ?></a>
                                        <?php endif; ?>
                                        <a class="btn btn-sm btn-ghost" href="<?= e(url('matches/edit.php?id=' . $mid)) ?>"><?= icon('edit', 14) ?></a>
                                    </div>
                                </div>

                                <?php if (!$completed): ?>
                                    <details class="bracket-config">
                                        <summary>Configure sides &amp; progression rules</summary>
                                        <div class="bracket-config-body">
                                            <?php foreach ([1, 2] as $sideNo):
                                                $curEntry = $sides[$mid][$sideNo]['entry_id'] ?? '';
                                            ?>
                                                <div class="config-slot">
                                                    <strong>Side <?= $sideNo ?></strong>
                                                    <form method="post" action="<?= e(url('knockout/index.php?tournament_id=' . $selectedTid)) ?>" class="mini-form">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="tournament_id" value="<?= (int)$selectedTid ?>">
                                                        <input type="hidden" name="action" value="set_side">
                                                        <input type="hidden" name="match_id" value="<?= $mid ?>">
                                                        <input type="hidden" name="side_no" value="<?= $sideNo ?>">
                                                        <select name="entry_id" aria-label="Manual team for side <?= $sideNo ?>">
                                                            <option value="">TBD</option>
                                                            <?php foreach ($entries as $en): ?>
                                                                <option value="<?= (int)$en['entry_id'] ?>"<?= selected((string)$en['entry_id'], (string)$curEntry) ?>><?= e($en['team_name']) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="btn btn-sm btn-secondary">Set</button>
                                                    </form>

                                                    <?php if ($groups): ?>
                                                        <form method="post" action="<?= e(url('knockout/index.php?tournament_id=' . $selectedTid)) ?>" class="mini-form">
                                                            <?= csrf_field() ?>
                                                            <input type="hidden" name="tournament_id" value="<?= (int)$selectedTid ?>">
                                                            <input type="hidden" name="action" value="set_source">
                                                            <input type="hidden" name="source_type" value="group">
                                                            <input type="hidden" name="match_id" value="<?= $mid ?>">
                                                            <input type="hidden" name="side_no" value="<?= $sideNo ?>">
                                                            <select name="source_group_id" required>
                                                                <option value="">From group…</option>
                                                                <?php foreach ($groups as $g): ?>
                                                                    <option value="<?= (int)$g['group_id'] ?>"><?= e($g['group_name']) ?></option>
                                                                <?php endforeach; ?>
                                                            </select>
                                                            <input type="number" name="qualifying_rank" min="1" max="16" value="1" class="num-xs" title="Group rank">
                                                            <button type="submit" class="btn btn-sm btn-ghost">Link</button>
                                                        </form>
                                                    <?php endif; ?>

                                                    <form method="post" action="<?= e(url('knockout/index.php?tournament_id=' . $selectedTid)) ?>" class="mini-form">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="tournament_id" value="<?= (int)$selectedTid ?>">
                                                        <input type="hidden" name="action" value="set_source">
                                                        <input type="hidden" name="source_type" value="match">
                                                        <input type="hidden" name="match_id" value="<?= $mid ?>">
                                                        <input type="hidden" name="side_no" value="<?= $sideNo ?>">
                                                        <select name="source_match_id" required>
                                                            <option value="">Winner of match…</option>
                                                            <?php foreach ($allTournamentMatches as $sm):
                                                                if ((int)$sm['match_id'] === $mid) continue;
                                                            ?>
                                                                <option value="<?= (int)$sm['match_id'] ?>"><?= e($sm['stage_name'] . ' M' . $sm['match_number']) ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                        <button type="submit" class="btn btn-sm btn-ghost">Link</button>
                                                    </form>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
