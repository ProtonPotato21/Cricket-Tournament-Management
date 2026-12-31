<?php
/**
 * Feature 9 — CSV Export endpoint for filtered reports.
 * Protects against CSV formula injection via csv_safe().
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_once __DIR__ . '/../includes/analytics.php';
require_login();

$pdo = db();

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
    'date_from'     => $dateFrom,
    'date_to'       => $dateTo,
];

$filename = 'cricket_report_' . $tab . '_' . date('Y-m-d') . '.csv';
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'w');
if ($out === false) {
    exit('Could not open export stream.');
}

// UTF-8 BOM so Excel opens names correctly.
fwrite($out, "\xEF\xBB\xBF");

if ($tab === 'teams') {
    fputcsv($out, ['Team', 'Department', 'Matches', 'Completed', 'Won', 'Lost', 'Tied', 'No Result', 'Win %', 'Runs For', 'Runs Against', 'Wickets Taken']);
    foreach (compute_team_performance_report($pdo, $filters) as $r) {
        fputcsv($out, [
            csv_safe($r['team_name']),
            csv_safe($r['department'] ?? ''),
            (int)$r['matches'],
            (int)$r['completed'],
            (int)$r['won'],
            (int)$r['lost'],
            (int)$r['tied'],
            (int)$r['no_result'],
            number_format((float)$r['win_pct'], 1),
            (int)$r['runs_scored'],
            (int)$r['runs_allowed'],
            (int)$r['wickets_taken'],
        ]);
    }
} elseif ($tab === 'players') {
    fputcsv($out, ['Player', 'Role', 'Matches', 'Innings Batted', 'Runs', 'Balls', 'HS', '4s', '6s', 'Batting Avg', 'Strike Rate', 'Overs Bowled', 'Runs Conceded', 'Wickets', 'Economy']);
    foreach (compute_player_stats($pdo, $filters) as $r) {
        fputcsv($out, [
            csv_safe($r['player_name']),
            csv_safe($r['playing_role']),
            (int)$r['matches_played'],
            (int)$r['innings_batted'],
            (int)$r['runs'],
            (int)$r['balls_faced'],
            (int)$r['highest_score'],
            (int)$r['fours'],
            (int)$r['sixes'],
            $r['batting_avg'] !== null ? number_format((float)$r['batting_avg'], 2) : '',
            $r['strike_rate'] !== null ? number_format((float)$r['strike_rate'], 1) : '',
            $r['overs_display'],
            (int)$r['runs_conceded'],
            (int)$r['wickets'],
            $r['economy'] !== null ? number_format((float)$r['economy'], 2) : '',
        ]);
    }
} elseif ($tab === 'summary') {
    fputcsv($out, ['Tournament', 'Format', 'Type', 'Start Date', 'End Date', 'Teams', 'Completed Matches', 'Total Matches', 'Venues Used', 'Total Runs', 'Total Wickets', 'Champion', 'Runner-up']);
    $st = $pdo->prepare(
        'SELECT t.tournament_id, t.tournament_name, t.match_format, t.tournament_type, t.start_date, t.end_date,
                (SELECT COUNT(*) FROM team_entry te WHERE te.tournament_id = t.tournament_id) AS teams_count,
                (SELECT COUNT(*) FROM cricket_match m INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS matches_total,
                (SELECT COUNT(*) FROM cricket_match m INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id AND m.match_status = \'COMPLETED\') AS matches_completed,
                (SELECT COUNT(DISTINCT m.venue_id) FROM cricket_match m INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS venues_used,
                (SELECT COALESCE(SUM(bc.runs), 0) FROM batting_card bc INNER JOIN cricket_match m ON m.match_id = bc.match_id INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id)
                + (SELECT COALESCE(SUM(i.wide_runs + i.no_ball_runs + i.bye_runs + i.leg_bye_runs + i.penalty_runs), 0) FROM innings i INNER JOIN cricket_match m ON m.match_id = i.match_id INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS total_runs,
                (SELECT COALESCE(SUM(bw.wickets), 0) FROM bowling_card bw INNER JOIN cricket_match m ON m.match_id = bw.match_id INNER JOIN tournament_stage s ON s.stage_id = m.stage_id WHERE s.tournament_id = t.tournament_id) AS total_wickets
         FROM tournament t' . ($filterTournament ? ' WHERE t.tournament_id = ?' : '') . '
         ORDER BY t.start_date DESC'
    );
    $st->execute($filterTournament ? [$filterTournament] : []);
    foreach ($st->fetchAll() as $r) {
        $champ = get_tournament_champion($pdo, (int)$r['tournament_id']);
        fputcsv($out, [
            csv_safe($r['tournament_name']),
            csv_safe($r['match_format']),
            csv_safe($r['tournament_type']),
            $r['start_date'],
            $r['end_date'],
            (int)$r['teams_count'],
            (int)$r['matches_completed'],
            (int)$r['matches_total'],
            (int)$r['venues_used'],
            (int)$r['total_runs'],
            (int)$r['total_wickets'],
            $champ ? csv_safe($champ['champion_name']) : '',
            $champ ? csv_safe($champ['runner_name']) : '',
        ]);
    }
} else {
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
        $where[] = 'EXISTS (SELECT 1 FROM match_side ms_t INNER JOIN team_entry te_t ON te_t.entry_id = ms_t.entry_id WHERE ms_t.match_id = m.match_id AND te_t.team_id = ?)';
        $params[] = $filterTeam;
    }
    if ($filterPlayer) {
        $where[] = '(EXISTS (SELECT 1 FROM match_lineup ml WHERE ml.match_id = m.match_id AND ml.player_id = ?) OR EXISTS (SELECT 1 FROM batting_card bc WHERE bc.match_id = m.match_id AND bc.player_id = ?) OR EXISTS (SELECT 1 FROM bowling_card bw WHERE bw.match_id = m.match_id AND bw.player_id = ?))';
        $params[] = $filterPlayer;
        $params[] = $filterPlayer;
        $params[] = $filterPlayer;
    }

    $st = $pdo->prepare(
        'SELECT m.match_id, m.match_number, m.scheduled_at, m.match_status,
                t.tournament_name, s.stage_name, g.group_name, v.venue_name, v.city,
                mr.result_type, mr.decision_notes
         FROM cricket_match m
         INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
         INNER JOIN tournament t ON t.tournament_id = s.tournament_id
         INNER JOIN venue v ON v.venue_id = m.venue_id
         LEFT JOIN tournament_group g ON g.group_id = m.group_id
         LEFT JOIN match_result mr ON mr.match_id = m.match_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY m.scheduled_at DESC'
    );
    $st->execute($params);
    $rows = $st->fetchAll();

    $mids = array_column($rows, 'match_id');
    $sides = [];
    if ($mids) {
        $ph = implode(',', array_fill(0, count($mids), '?'));
        $sd = $pdo->prepare("SELECT ms.match_id, ms.side_no, tm.team_name FROM match_side ms LEFT JOIN team_entry te ON te.entry_id = ms.entry_id LEFT JOIN team tm ON tm.team_id = te.team_id WHERE ms.match_id IN ($ph)");
        $sd->execute($mids);
        foreach ($sd->fetchAll() as $x) {
            $sides[(int)$x['match_id']][(int)$x['side_no']] = $x['team_name'] ?? 'TBD';
        }
    }

    fputcsv($out, ['Date', 'Tournament', 'Stage', 'Group', 'Match #', 'Side 1', 'Side 2', 'Venue', 'City', 'Status', 'Result Type', 'Result Notes']);
    foreach ($rows as $r) {
        $mid = (int)$r['match_id'];
        fputcsv($out, [
            $r['scheduled_at'],
            csv_safe($r['tournament_name']),
            csv_safe($r['stage_name']),
            csv_safe($r['group_name'] ?? ''),
            (int)$r['match_number'],
            csv_safe($sides[$mid][1] ?? 'TBD'),
            csv_safe($sides[$mid][2] ?? 'TBD'),
            csv_safe($r['venue_name']),
            csv_safe($r['city']),
            csv_safe($r['match_status']),
            csv_safe($r['result_type'] ?? ''),
            csv_safe($r['decision_notes'] ?? ''),
        ]);
    }
}

fclose($out);
exit;
