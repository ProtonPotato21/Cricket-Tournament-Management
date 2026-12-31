<?php
/**
 * Shared SQL-based cricket analytics and calculations (Features 5–9).
 *
 * All metrics (points table, NRR, batting average, strike rate, bowling
 * economy, knockout qualification, and champion/runner-up detection) are
 * computed directly from the normalized MySQL tables using prepared SQL.
 */

declare(strict_types=1);

/**
 * Format legal balls as cricket overs notation, e.g. 94 -> "15.4", 120 -> "20.0".
 */
function format_overs(int $legalBalls): string
{
    if ($legalBalls < 0) {
        $legalBalls = 0;
    }
    $completedOvers = intdiv($legalBalls, 6);
    $remBalls = $legalBalls % 6;
    return $completedOvers . '.' . $remBalls;
}

/**
 * Format Net Run Rate with an explicit sign and 3 decimals, e.g. "+0.900".
 */
function format_nrr(float $nrr): string
{
    if (abs($nrr) < 0.0005) {
        return '0.000';
    }
    return ($nrr > 0 ? '+' : '') . number_format($nrr, 3, '.', '');
}

/**
 * Sanitize a string before exporting to CSV (neutralize spreadsheet formulas).
 */
function csv_safe(mixed $value): string
{
    $s = (string)$value;
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $s;
    }
    return $s;
}

/**
 * Compute summaries for each innings of a single match using explicit SQL.
 * Returns array keyed by innings_no (1 or 2).
 */
function compute_match_innings_summary(PDO $pdo, int $matchId): array
{
    $stmt = $pdo->prepare(
        'SELECT i.match_id, i.innings_no, i.batting_side_no, i.ball_limit,
                i.wide_runs, i.no_ball_runs, i.bye_runs, i.leg_bye_runs, i.penalty_runs,
                i.all_out, i.innings_status,
                ms.entry_id,
                tm.team_name,
                COALESCE(b.bat_runs, 0) AS bat_runs,
                COALESCE(b.bat_balls, 0) AS bat_balls,
                COALESCE(b.bat_wickets, 0) AS bat_wickets,
                COALESCE(b.bat_entries, 0) AS bat_entries,
                COALESCE(bw.bowl_balls, 0) AS bowl_balls,
                COALESCE(bw.bowl_wickets, 0) AS bowl_wickets,
                COALESCE(bw.bowl_runs, 0) AS bowl_runs
         FROM innings i
         LEFT JOIN match_side ms ON ms.match_id = i.match_id AND ms.side_no = i.batting_side_no
         LEFT JOIN team_entry te ON te.entry_id = ms.entry_id
         LEFT JOIN team tm ON tm.team_id = te.team_id
         LEFT JOIN (
             SELECT match_id, innings_no,
                    SUM(runs) AS bat_runs,
                    SUM(balls_faced) AS bat_balls,
                    SUM(CASE WHEN dismissal_type NOT IN (\'not out\', \'retired hurt\') THEN 1 ELSE 0 END) AS bat_wickets,
                    COUNT(*) AS bat_entries
             FROM batting_card
             WHERE match_id = ?
             GROUP BY match_id, innings_no
         ) b ON b.match_id = i.match_id AND b.innings_no = i.innings_no
         LEFT JOIN (
             SELECT match_id, innings_no,
                    SUM(legal_balls) AS bowl_balls,
                    SUM(wickets) AS bowl_wickets,
                    SUM(runs_conceded) AS bowl_runs
             FROM bowling_card
             WHERE match_id = ?
             GROUP BY match_id, innings_no
         ) bw ON bw.match_id = i.match_id AND bw.innings_no = i.innings_no
         WHERE i.match_id = ?
         ORDER BY i.innings_no ASC'
    );
    $stmt->execute([$matchId, $matchId, $matchId]);

    $result = [];
    foreach ($stmt->fetchAll() as $row) {
        $extras = (int)$row['wide_runs'] + (int)$row['no_ball_runs']
            + (int)$row['bye_runs'] + (int)$row['leg_bye_runs'] + (int)$row['penalty_runs'];
        $totalRuns = (int)$row['bat_runs'] + $extras;
        $legalBalls = (int)$row['bowl_balls'] > 0 ? (int)$row['bowl_balls'] : (int)$row['bat_balls'];
        $wickets = max((int)$row['bat_wickets'], (int)$row['bowl_wickets']);
        $nrrBalls = (int)$row['all_out'] === 1 ? (int)$row['ball_limit'] : $legalBalls;

        $row['extras'] = $extras;
        $row['total_runs'] = $totalRuns;
        $row['legal_balls'] = $legalBalls;
        $row['overs_display'] = format_overs($legalBalls);
        $row['wickets'] = $wickets;
        $row['nrr_balls'] = $nrrBalls;
        $row['run_rate'] = $legalBalls > 0 ? ($totalRuns / ($legalBalls / 6.0)) : 0.0;
        $result[(int)$row['innings_no']] = $row;
    }

    return $result;
}

/**
 * Compute innings summaries for a list of match IDs in one SQL query.
 * Returns [match_id => [innings_no => summary]].
 */
function compute_innings_summaries_bulk(PDO $pdo, array $matchIds): array
{
    $matchIds = array_values(array_unique(array_filter(array_map('intval', $matchIds), function (int $id): bool {
        return $id > 0;
    })));
    if (!$matchIds) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($matchIds), '?'));
    $params = array_merge($matchIds, $matchIds, $matchIds);

    $stmt = $pdo->prepare(
        "SELECT i.match_id, i.innings_no, i.batting_side_no, i.ball_limit,
                i.wide_runs, i.no_ball_runs, i.bye_runs, i.leg_bye_runs, i.penalty_runs,
                i.all_out, i.innings_status,
                ms.entry_id,
                COALESCE(b.bat_runs, 0) AS bat_runs,
                COALESCE(b.bat_balls, 0) AS bat_balls,
                COALESCE(b.bat_wickets, 0) AS bat_wickets,
                COALESCE(bw.bowl_balls, 0) AS bowl_balls,
                COALESCE(bw.bowl_wickets, 0) AS bowl_wickets
         FROM innings i
         LEFT JOIN match_side ms ON ms.match_id = i.match_id AND ms.side_no = i.batting_side_no
         LEFT JOIN (
             SELECT match_id, innings_no,
                    SUM(runs) AS bat_runs,
                    SUM(balls_faced) AS bat_balls,
                    SUM(CASE WHEN dismissal_type NOT IN ('not out', 'retired hurt') THEN 1 ELSE 0 END) AS bat_wickets
             FROM batting_card
             WHERE match_id IN ($placeholders)
             GROUP BY match_id, innings_no
         ) b ON b.match_id = i.match_id AND b.innings_no = i.innings_no
         LEFT JOIN (
             SELECT match_id, innings_no,
                    SUM(legal_balls) AS bowl_balls,
                    SUM(wickets) AS bowl_wickets
             FROM bowling_card
             WHERE match_id IN ($placeholders)
             GROUP BY match_id, innings_no
         ) bw ON bw.match_id = i.match_id AND bw.innings_no = i.innings_no
         WHERE i.match_id IN ($placeholders)
         ORDER BY i.match_id ASC, i.innings_no ASC"
    );
    $stmt->execute($params);

    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $mid = (int)$row['match_id'];
        $extras = (int)$row['wide_runs'] + (int)$row['no_ball_runs']
            + (int)$row['bye_runs'] + (int)$row['leg_bye_runs'] + (int)$row['penalty_runs'];
        $totalRuns = (int)$row['bat_runs'] + $extras;
        $legalBalls = (int)$row['bowl_balls'] > 0 ? (int)$row['bowl_balls'] : (int)$row['bat_balls'];
        $wickets = max((int)$row['bat_wickets'], (int)$row['bowl_wickets']);
        $nrrBalls = (int)$row['all_out'] === 1 ? (int)$row['ball_limit'] : $legalBalls;

        $row['extras'] = $extras;
        $row['total_runs'] = $totalRuns;
        $row['legal_balls'] = $legalBalls;
        $row['overs_display'] = format_overs($legalBalls);
        $row['wickets'] = $wickets;
        $row['nrr_balls'] = $nrrBalls;
        $map[$mid][(int)$row['innings_no']] = $row;
    }

    return $map;
}

/**
 * Compute points table rows for a tournament (or a specific group inside it).
 *
 * Uses official ICC Net Run Rate formula:
 *   NRR = (Runs Scored / Overs Faced) - (Runs Conceded / Overs Bowled)
 * When an innings is all_out = 1, the full ball_limit counts as overs faced.
 */
function compute_points_table(PDO $pdo, int $tournamentId, ?int $groupId = null): array
{
    $tStmt = $pdo->prepare(
        'SELECT tournament_id, tournament_name, match_format, tournament_type,
                default_ball_limit, win_points, loss_points, tie_points, no_result_points
         FROM tournament WHERE tournament_id = ? LIMIT 1'
    );
    $tStmt->execute([$tournamentId]);
    $tournament = $tStmt->fetch();
    if (!$tournament) {
        return [];
    }

    $qualifyingPlaces = 0;
    if ($groupId !== null) {
        $gStmt = $pdo->prepare('SELECT qualifying_places FROM tournament_group WHERE group_id = ? AND tournament_id = ? LIMIT 1');
        $gStmt->execute([$groupId, $tournamentId]);
        $qualifyingPlaces = (int)($gStmt->fetchColumn() ?: 0);

        $entryStmt = $pdo->prepare(
            'SELECT te.entry_id, te.team_id, tm.team_name, tm.department, te.manager_name
             FROM group_membership gm
             INNER JOIN team_entry te ON te.entry_id = gm.entry_id
             INNER JOIN team tm ON tm.team_id = te.team_id
             WHERE gm.group_id = ? AND te.tournament_id = ?
             ORDER BY tm.team_name ASC'
        );
        $entryStmt->execute([$groupId, $tournamentId]);
    } else {
        $entryStmt = $pdo->prepare(
            'SELECT te.entry_id, te.team_id, tm.team_name, tm.department, te.manager_name
             FROM team_entry te
             INNER JOIN team tm ON tm.team_id = te.team_id
             WHERE te.tournament_id = ?
             ORDER BY tm.team_name ASC'
        );
        $entryStmt->execute([$tournamentId]);
    }

    $rows = [];
    foreach ($entryStmt->fetchAll() as $entry) {
        $eid = (int)$entry['entry_id'];
        $rows[$eid] = [
            'entry_id'        => $eid,
            'team_id'         => (int)$entry['team_id'],
            'team_name'       => (string)$entry['team_name'],
            'department'      => $entry['department'],
            'manager_name'    => (string)$entry['manager_name'],
            'played'          => 0,
            'won'             => 0,
            'lost'            => 0,
            'tied'            => 0,
            'no_result'       => 0,
            'points'          => 0,
            'runs_for'        => 0,
            'balls_for'       => 0,
            'runs_against'    => 0,
            'balls_against'   => 0,
            'nrr'             => 0.0,
            'qualified'       => false,
            'rank'            => 0,
        ];
    }

    if (!$rows) {
        return [];
    }

    // Fetch group/league stage matches with results. If filtering an overall
    // table for a tournament with no groups, include all non-knockout matches
    // (or all matches if none are marked GROUP/LEAGUE).
    if ($groupId !== null) {
        $mStmt = $pdo->prepare(
            'SELECT m.match_id, m.match_status,
                    mr.winner_side_no, mr.result_type,
                    s1.entry_id AS side1_entry,
                    s2.entry_id AS side2_entry
             FROM cricket_match m
             INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
             INNER JOIN match_result mr ON mr.match_id = m.match_id
             LEFT JOIN match_side s1 ON s1.match_id = m.match_id AND s1.side_no = 1
             LEFT JOIN match_side s2 ON s2.match_id = m.match_id AND s2.side_no = 2
             WHERE ts.tournament_id = ? AND m.group_id = ?
               AND m.match_status IN (\'COMPLETED\', \'NO_RESULT\', \'ABANDONED\')'
        );
        $mStmt->execute([$tournamentId, $groupId]);
    } else {
        $mStmt = $pdo->prepare(
            'SELECT m.match_id, m.match_status,
                    mr.winner_side_no, mr.result_type,
                    s1.entry_id AS side1_entry,
                    s2.entry_id AS side2_entry
             FROM cricket_match m
             INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
             INNER JOIN match_result mr ON mr.match_id = m.match_id
             LEFT JOIN match_side s1 ON s1.match_id = m.match_id AND s1.side_no = 1
             LEFT JOIN match_side s2 ON s2.match_id = m.match_id AND s2.side_no = 2
             WHERE ts.tournament_id = ?
               AND ts.stage_type IN (\'GROUP\', \'LEAGUE\')
               AND m.match_status IN (\'COMPLETED\', \'NO_RESULT\', \'ABANDONED\')'
        );
        $mStmt->execute([$tournamentId]);
    }

    $matches = $mStmt->fetchAll();
    $matchIds = array_column($matches, 'match_id');
    $inningsBulk = compute_innings_summaries_bulk($pdo, $matchIds);

    $winPts = (int)$tournament['win_points'];
    $lossPts = (int)$tournament['loss_points'];
    $tiePts = (int)$tournament['tie_points'];
    $nrPts = (int)$tournament['no_result_points'];

    foreach ($matches as $m) {
        $e1 = $m['side1_entry'] !== null ? (int)$m['side1_entry'] : 0;
        $e2 = $m['side2_entry'] !== null ? (int)$m['side2_entry'] : 0;
        if (!isset($rows[$e1]) || !isset($rows[$e2])) {
            continue;
        }

        $resultType = strtoupper((string)$m['result_type']);
        $winnerSide = $m['winner_side_no'] !== null ? (int)$m['winner_side_no'] : null;

        $rows[$e1]['played']++;
        $rows[$e2]['played']++;

        if ($resultType === 'WIN' && ($winnerSide === 1 || $winnerSide === 2)) {
            $winner = $winnerSide === 1 ? $e1 : $e2;
            $loser = $winnerSide === 1 ? $e2 : $e1;
            $rows[$winner]['won']++;
            $rows[$winner]['points'] += $winPts;
            $rows[$loser]['lost']++;
            $rows[$loser]['points'] += $lossPts;
        } elseif ($resultType === 'TIE') {
            $rows[$e1]['tied']++;
            $rows[$e2]['tied']++;
            $rows[$e1]['points'] += $tiePts;
            $rows[$e2]['points'] += $tiePts;
        } else {
            // NO_RESULT or ABANDONED
            $rows[$e1]['no_result']++;
            $rows[$e2]['no_result']++;
            $rows[$e1]['points'] += $nrPts;
            $rows[$e2]['points'] += $nrPts;
        }

        // Accumulate NRR runs & balls only when innings scorecard data exists.
        $mid = (int)$m['match_id'];
        if (isset($inningsBulk[$mid][1], $inningsBulk[$mid][2])) {
            $inn1 = $inningsBulk[$mid][1];
            $inn2 = $inningsBulk[$mid][2];
            $b1 = (int)$inn1['entry_id'];
            $b2 = (int)$inn2['entry_id'];

            if (isset($rows[$b1], $rows[$b2]) && (int)$inn1['nrr_balls'] > 0 && (int)$inn2['nrr_balls'] > 0) {
                $rows[$b1]['runs_for'] += (int)$inn1['total_runs'];
                $rows[$b1]['balls_for'] += (int)$inn1['nrr_balls'];
                $rows[$b1]['runs_against'] += (int)$inn2['total_runs'];
                $rows[$b1]['balls_against'] += (int)$inn2['nrr_balls'];

                $rows[$b2]['runs_for'] += (int)$inn2['total_runs'];
                $rows[$b2]['balls_for'] += (int)$inn2['nrr_balls'];
                $rows[$b2]['runs_against'] += (int)$inn1['total_runs'];
                $rows[$b2]['balls_against'] += (int)$inn1['nrr_balls'];
            }
        }
    }

    foreach ($rows as &$r) {
        $rrFor = $r['balls_for'] > 0 ? ($r['runs_for'] / ($r['balls_for'] / 6.0)) : 0.0;
        $rrAgainst = $r['balls_against'] > 0 ? ($r['runs_against'] / ($r['balls_against'] / 6.0)) : 0.0;
        $r['nrr'] = ($r['balls_for'] > 0 || $r['balls_against'] > 0) ? ($rrFor - $rrAgainst) : 0.0;
        $r['overs_for'] = format_overs($r['balls_for']);
        $r['overs_against'] = format_overs($r['balls_against']);
    }
    unset($r);

    $sorted = array_values($rows);
    usort($sorted, static function (array $a, array $b): int {
        if ($b['points'] !== $a['points']) {
            return $b['points'] <=> $a['points'];
        }
        if (abs($b['nrr'] - $a['nrr']) > 0.00001) {
            return $b['nrr'] <=> $a['nrr'];
        }
        if ($b['won'] !== $a['won']) {
            return $b['won'] <=> $a['won'];
        }
        return strcasecmp($a['team_name'], $b['team_name']);
    });

    foreach ($sorted as $idx => &$r) {
        $r['rank'] = $idx + 1;
        if ($qualifyingPlaces > 0 && $r['rank'] <= $qualifyingPlaces && $r['played'] > 0) {
            $r['qualified'] = true;
        }
    }
    unset($r);

    return $sorted;
}

/**
 * Determine Champion and Runner-Up for a tournament from the highest-order
 * KNOCKOUT stage match that has been COMPLETED with a winning side.
 */
function get_tournament_champion(PDO $pdo, int $tournamentId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT m.match_id, m.match_number, ts.stage_name, ts.stage_order,
                mr.winner_side_no, mr.result_type, mr.decision_notes, mr.finalized_at,
                s1.entry_id AS side1_entry, t1.team_name AS side1_name,
                s2.entry_id AS side2_entry, t2.team_name AS side2_name
         FROM cricket_match m
         INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
         INNER JOIN match_result mr ON mr.match_id = m.match_id
         LEFT JOIN match_side s1 ON s1.match_id = m.match_id AND s1.side_no = 1
         LEFT JOIN team_entry te1 ON te1.entry_id = s1.entry_id
         LEFT JOIN team t1 ON t1.team_id = te1.team_id
         LEFT JOIN match_side s2 ON s2.match_id = m.match_id AND s2.side_no = 2
         LEFT JOIN team_entry te2 ON te2.entry_id = s2.entry_id
         LEFT JOIN team t2 ON t2.team_id = te2.team_id
         WHERE ts.tournament_id = ?
           AND ts.stage_type = \'KNOCKOUT\'
           AND m.match_status = \'COMPLETED\'
           AND mr.result_type = \'WIN\'
           AND mr.winner_side_no IN (1, 2)
           AND (
               LOWER(ts.stage_name) LIKE \'%final%\'
               AND LOWER(ts.stage_name) NOT LIKE \'%semi%\'
               AND LOWER(ts.stage_name) NOT LIKE \'%quarter%\'
           )
         ORDER BY ts.stage_order DESC, m.match_number DESC
         LIMIT 1'
    );
    $stmt->execute([$tournamentId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $winnerSide = (int)$row['winner_side_no'];
    return [
        'match_id'       => (int)$row['match_id'],
        'stage_name'     => (string)$row['stage_name'],
        'champion_entry' => $winnerSide === 1 ? (int)$row['side1_entry'] : (int)$row['side2_entry'],
        'champion_name'  => $winnerSide === 1 ? (string)$row['side1_name'] : (string)$row['side2_name'],
        'runner_entry'   => $winnerSide === 1 ? (int)$row['side2_entry'] : (int)$row['side1_entry'],
        'runner_name'    => $winnerSide === 1 ? (string)$row['side2_name'] : (string)$row['side1_name'],
        'decision_notes' => (string)($row['decision_notes'] ?? ''),
        'finalized_at'   => (string)$row['finalized_at'],
    ];
}

/**
 * Compute aggregated player batting & bowling statistics with optional filters:
 *   tournament_id, team_id, venue_id, date_from, date_to, role, search, match_ids
 *
 * Separate derived tables for batting and bowling prevent join fan-out / double counting.
 */
function compute_player_stats(PDO $pdo, array $filters = []): array
{
    $matchWhere = [];
    $matchParams = [];

    if (!empty($filters['tournament_id'])) {
        $matchWhere[] = 'ts.tournament_id = ?';
        $matchParams[] = (int)$filters['tournament_id'];
    }
    if (!empty($filters['venue_id'])) {
        $matchWhere[] = 'm.venue_id = ?';
        $matchParams[] = (int)$filters['venue_id'];
    }
    if (!empty($filters['date_from'])) {
        $matchWhere[] = 'DATE(m.scheduled_at) >= ?';
        $matchParams[] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $matchWhere[] = 'DATE(m.scheduled_at) <= ?';
        $matchParams[] = (string)$filters['date_to'];
    }
    if (!empty($filters['team_id'])) {
        $tid = (int)$filters['team_id'];
        $matchWhere[] = 'EXISTS (
            SELECT 1 FROM match_side ms_f
            INNER JOIN team_entry te_f ON te_f.entry_id = ms_f.entry_id
            WHERE ms_f.match_id = m.match_id AND te_f.team_id = ?
        )';
        $matchParams[] = $tid;
    }

    $matchWhereSql = $matchWhere ? (' AND ' . implode(' AND ', $matchWhere)) : '';

    $playerWhere = [];
    $playerParams = [];
    if (!empty($filters['role'])) {
        $playerWhere[] = 'p.playing_role = ?';
        $playerParams[] = (string)$filters['role'];
    }
    if (!empty($filters['search'])) {
        $playerWhere[] = 'p.player_name LIKE ?';
        $playerParams[] = '%' . (string)$filters['search'] . '%';
    }
    if (!empty($filters['player_id'])) {
        $playerWhere[] = 'p.player_id = ?';
        $playerParams[] = (int)$filters['player_id'];
    }
    if (!empty($filters['team_id'])) {
        $tid = (int)$filters['team_id'];
        $playerWhere[] = '(
            EXISTS (
                SELECT 1 FROM squad_member sm_f
                INNER JOIN team_entry te_sm ON te_sm.entry_id = sm_f.entry_id
                WHERE sm_f.player_id = p.player_id AND te_sm.team_id = ?
                ' . (!empty($filters['tournament_id']) ? 'AND te_sm.tournament_id = ?' : '') . '
            )
            OR COALESCE(bat.innings_batted, 0) > 0
            OR COALESCE(bowl.innings_bowled, 0) > 0
        )';
        $playerParams[] = $tid;
        if (!empty($filters['tournament_id'])) {
            $playerParams[] = (int)$filters['tournament_id'];
        }
    }

    $playerWhereSql = $playerWhere ? (' WHERE ' . implode(' AND ', $playerWhere)) : '';

    $sql = "SELECT p.player_id, p.player_name, p.playing_role, p.batting_style, p.bowling_style,
                   COALESCE(bat.innings_batted, 0) AS innings_batted,
                   COALESCE(bat.runs, 0) AS runs,
                   COALESCE(bat.balls_faced, 0) AS balls_faced,
                   COALESCE(bat.fours, 0) AS fours,
                   COALESCE(bat.sixes, 0) AS sixes,
                   COALESCE(bat.highest_score, 0) AS highest_score,
                   COALESCE(bat.dismissals, 0) AS dismissals,
                   COALESCE(bowl.innings_bowled, 0) AS innings_bowled,
                   COALESCE(bowl.legal_balls, 0) AS legal_balls,
                   COALESCE(bowl.runs_conceded, 0) AS runs_conceded,
                   COALESCE(bowl.wickets, 0) AS wickets,
                   COALESCE(mp.matches_played, 0) AS matches_played
            FROM player p
            LEFT JOIN (
                SELECT bc.player_id,
                       COUNT(*) AS innings_batted,
                       SUM(bc.runs) AS runs,
                       SUM(bc.balls_faced) AS balls_faced,
                       SUM(bc.fours) AS fours,
                       SUM(bc.sixes) AS sixes,
                       MAX(bc.runs) AS highest_score,
                       SUM(CASE WHEN bc.dismissal_type NOT IN ('not out', 'retired hurt') THEN 1 ELSE 0 END) AS dismissals
                FROM batting_card bc
                INNER JOIN cricket_match m ON m.match_id = bc.match_id
                INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
                WHERE 1=1 $matchWhereSql
                GROUP BY bc.player_id
            ) bat ON bat.player_id = p.player_id
            LEFT JOIN (
                SELECT bw.player_id,
                       COUNT(*) AS innings_bowled,
                       SUM(bw.legal_balls) AS legal_balls,
                       SUM(bw.runs_conceded) AS runs_conceded,
                       SUM(bw.wickets) AS wickets
                FROM bowling_card bw
                INNER JOIN cricket_match m ON m.match_id = bw.match_id
                INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
                WHERE 1=1 $matchWhereSql
                GROUP BY bw.player_id
            ) bowl ON bowl.player_id = p.player_id
            LEFT JOIN (
                SELECT u.player_id, COUNT(DISTINCT u.match_id) AS matches_played
                FROM (
                    SELECT ml.player_id, ml.match_id FROM match_lineup ml
                    INNER JOIN cricket_match m ON m.match_id = ml.match_id
                    INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
                    WHERE 1=1 $matchWhereSql
                    UNION
                    SELECT bc2.player_id, bc2.match_id FROM batting_card bc2
                    INNER JOIN cricket_match m ON m.match_id = bc2.match_id
                    INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
                    WHERE 1=1 $matchWhereSql
                    UNION
                    SELECT bw2.player_id, bw2.match_id FROM bowling_card bw2
                    INNER JOIN cricket_match m ON m.match_id = bw2.match_id
                    INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
                    WHERE 1=1 $matchWhereSql
                ) u
                GROUP BY u.player_id
            ) mp ON mp.player_id = p.player_id
            $playerWhereSql
            ORDER BY runs DESC, wickets DESC, p.player_name ASC";

    $params = array_merge(
        $matchParams, // bat
        $matchParams, // bowl
        $matchParams, // mp lineup
        $matchParams, // mp batting
        $matchParams, // mp bowling
        $playerParams
    );

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $runs = (int)$r['runs'];
        $balls = (int)$r['balls_faced'];
        $dismissals = (int)$r['dismissals'];
        $legalBalls = (int)$r['legal_balls'];
        $runsConceded = (int)$r['runs_conceded'];
        $wickets = (int)$r['wickets'];

        $r['batting_avg'] = $dismissals > 0 ? ($runs / $dismissals) : null;
        $r['strike_rate'] = $balls > 0 ? (($runs / $balls) * 100.0) : null;
        $r['overs_display'] = format_overs($legalBalls);
        $r['bowling_avg'] = $wickets > 0 ? ($runsConceded / $wickets) : null;
        $r['economy'] = $legalBalls > 0 ? ($runsConceded / ($legalBalls / 6.0)) : null;
    }
    unset($r);

    return $rows;
}

/**
 * Compute aggregated team performance across filtered matches.
 */
function compute_team_performance_report(PDO $pdo, array $filters = []): array
{
    $where = ['1=1'];
    $params = [];

    if (!empty($filters['tournament_id'])) {
        $where[] = 'ts.tournament_id = ?';
        $params[] = (int)$filters['tournament_id'];
    }
    if (!empty($filters['venue_id'])) {
        $where[] = 'm.venue_id = ?';
        $params[] = (int)$filters['venue_id'];
    }
    if (!empty($filters['date_from'])) {
        $where[] = 'DATE(m.scheduled_at) >= ?';
        $params[] = (string)$filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $where[] = 'DATE(m.scheduled_at) <= ?';
        $params[] = (string)$filters['date_to'];
    }
    if (!empty($filters['team_id'])) {
        $where[] = '(t1.team_id = ? OR t2.team_id = ?)';
        $params[] = (int)$filters['team_id'];
        $params[] = (int)$filters['team_id'];
    }
    if (!empty($filters['player_id'])) {
        $pid = (int)$filters['player_id'];
        $where[] = '(
            EXISTS (SELECT 1 FROM match_lineup ml WHERE ml.match_id = m.match_id AND ml.player_id = ?)
            OR EXISTS (SELECT 1 FROM batting_card bc WHERE bc.match_id = m.match_id AND bc.player_id = ?)
            OR EXISTS (SELECT 1 FROM bowling_card bw WHERE bw.match_id = m.match_id AND bw.player_id = ?)
        )';
        $params[] = $pid;
        $params[] = $pid;
        $params[] = $pid;
    }

    $whereSql = implode(' AND ', $where);
    $stmt = $pdo->prepare(
        "SELECT m.match_id, m.match_status,
                mr.winner_side_no, mr.result_type,
                te1.entry_id AS e1, t1.team_id AS t1_id, t1.team_name AS t1_name, t1.department AS t1_dept,
                te2.entry_id AS e2, t2.team_id AS t2_id, t2.team_name AS t2_name, t2.department AS t2_dept
         FROM cricket_match m
         INNER JOIN tournament_stage ts ON ts.stage_id = m.stage_id
         LEFT JOIN match_result mr ON mr.match_id = m.match_id
         LEFT JOIN match_side s1 ON s1.match_id = m.match_id AND s1.side_no = 1
         LEFT JOIN team_entry te1 ON te1.entry_id = s1.entry_id
         LEFT JOIN team t1 ON t1.team_id = te1.team_id
         LEFT JOIN match_side s2 ON s2.match_id = m.match_id AND s2.side_no = 2
         LEFT JOIN team_entry te2 ON te2.entry_id = s2.entry_id
         LEFT JOIN team t2 ON t2.team_id = te2.team_id
         WHERE $whereSql
         ORDER BY m.scheduled_at DESC"
    );
    $stmt->execute($params);
    $matches = $stmt->fetchAll();

    $matchIds = array_column($matches, 'match_id');
    $inningsBulk = compute_innings_summaries_bulk($pdo, $matchIds);

    $teams = [];
    $init = static function (int $tid, string $name, ?string $dept) use (&$teams): void {
        if (!isset($teams[$tid])) {
            $teams[$tid] = [
                'team_id'      => $tid,
                'team_name'    => $name,
                'department'   => $dept,
                'matches'      => 0,
                'completed'    => 0,
                'won'          => 0,
                'lost'         => 0,
                'tied'         => 0,
                'no_result'    => 0,
                'runs_scored'  => 0,
                'runs_allowed' => 0,
                'wickets_taken'=> 0,
                'win_pct'      => 0.0,
            ];
        }
    };

    $filterTeamId = !empty($filters['team_id']) ? (int)$filters['team_id'] : null;

    foreach ($matches as $m) {
        $t1 = $m['t1_id'] !== null ? (int)$m['t1_id'] : null;
        $t2 = $m['t2_id'] !== null ? (int)$m['t2_id'] : null;
        $e1 = $m['e1'] !== null ? (int)$m['e1'] : null;
        $e2 = $m['e2'] !== null ? (int)$m['e2'] : null;

        if ($t1 !== null && ($filterTeamId === null || $filterTeamId === $t1)) {
            $init($t1, (string)$m['t1_name'], $m['t1_dept']);
            $teams[$t1]['matches']++;
        }
        if ($t2 !== null && ($filterTeamId === null || $filterTeamId === $t2)) {
            $init($t2, (string)$m['t2_name'], $m['t2_dept']);
            $teams[$t2]['matches']++;
        }

        if ($m['result_type'] !== null && $t1 !== null && $t2 !== null) {
            $res = strtoupper((string)$m['result_type']);
            $ws = $m['winner_side_no'] !== null ? (int)$m['winner_side_no'] : null;

            foreach ([[$t1, 1], [$t2, 2]] as [$tid, $sideNo]) {
                if (!isset($teams[$tid])) {
                    continue;
                }
                $teams[$tid]['completed']++;
                if ($res === 'WIN' && $ws === $sideNo) {
                    $teams[$tid]['won']++;
                } elseif ($res === 'WIN' && $ws !== null) {
                    $teams[$tid]['lost']++;
                } elseif ($res === 'TIE') {
                    $teams[$tid]['tied']++;
                } else {
                    $teams[$tid]['no_result']++;
                }
            }
        }

        $mid = (int)$m['match_id'];
        if (isset($inningsBulk[$mid])) {
            foreach ($inningsBulk[$mid] as $inn) {
                $battingEntry = (int)$inn['entry_id'];
                if ($battingEntry === $e1 && $t1 !== null) {
                    if (isset($teams[$t1])) {
                        $teams[$t1]['runs_scored'] += (int)$inn['total_runs'];
                    }
                    if ($t2 !== null && isset($teams[$t2])) {
                        $teams[$t2]['runs_allowed'] += (int)$inn['total_runs'];
                        $teams[$t2]['wickets_taken'] += (int)$inn['wickets'];
                    }
                } elseif ($battingEntry === $e2 && $t2 !== null) {
                    if (isset($teams[$t2])) {
                        $teams[$t2]['runs_scored'] += (int)$inn['total_runs'];
                    }
                    if ($t1 !== null && isset($teams[$t1])) {
                        $teams[$t1]['runs_allowed'] += (int)$inn['total_runs'];
                        $teams[$t1]['wickets_taken'] += (int)$inn['wickets'];
                    }
                }
            }
        }
    }

    foreach ($teams as &$t) {
        $t['win_pct'] = $t['completed'] > 0 ? (($t['won'] / $t['completed']) * 100.0) : 0.0;
    }
    unset($t);

    $list = array_values($teams);
    usort($list, static function (array $a, array $b): int {
        if ($b['won'] !== $a['won']) {
            return $b['won'] <=> $a['won'];
        }
        if ($b['win_pct'] !== $a['win_pct']) {
            return $b['win_pct'] <=> $a['win_pct'];
        }
        return strcasecmp($a['team_name'], $b['team_name']);
    });

    return $list;
}
