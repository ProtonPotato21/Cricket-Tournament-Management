<?php
/**
 * Server-side validation for all management forms.
 * Every validator returns [values, clean, errors]:
 *   values — trimmed strings for redisplaying the form
 *   clean  — typed data ready for a prepared statement (null when invalid)
 *   errors — field => message
 */

declare(strict_types=1);

function v_str(array $src, string $key): string
{
    return trim((string)($src[$key] ?? ''));
}

function v_valid_date(string $value): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $d !== false && $d->format('Y-m-d') === $value;
}

function v_valid_datetime_local(string $value): bool
{
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s'] as $format) {
        $d = DateTimeImmutable::createFromFormat('!' . $format, $value);
        if ($d !== false && $d->format($format) === $value) {
            return true;
        }
    }
    return false;
}

function v_to_mysql_datetime(string $value): string
{
    return (new DateTimeImmutable($value))->format('Y-m-d H:i:s');
}

/**
 * Strict integer parser: returns the integer when it is within [$min, $max].
 */
function v_int(mixed $value, int $min, int $max): ?int
{
    $s = trim((string)$value);
    if ($s === '' || !preg_match('/^-?\d+$/', $s)) {
        return null;
    }
    $i = (int)$s;
    return ($i >= $min && $i <= $max) ? $i : null;
}

function playing_roles(): array
{
    return ['Batter', 'Bowler', 'All-rounder', 'Wicket-keeper'];
}

function batting_styles(): array
{
    return ['Right-handed', 'Left-handed'];
}

function bowling_styles(): array
{
    return [
        'Right-arm fast',
        'Right-arm medium',
        'Right-arm off-spin',
        'Right-arm leg-spin',
        'Left-arm fast',
        'Left-arm medium',
        'Left-arm orthodox',
        'Left-arm wrist-spin',
    ];
}

function match_formats(): array
{
    return ['T20', 'T10', 'ODI', 'One-Day (40 overs)', 'Test', 'Other'];
}

function tournament_types(): array
{
    return ['Inter-Department', 'Intra-Department', 'Inter-University', 'Departmental League', 'Knockout Invitational', 'Invitational'];
}

function tournament_form_defaults(): array
{
    return [
        'tournament_name'    => '',
        'match_format'       => 'T20',
        'tournament_type'    => 'Inter-Department',
        'start_date'         => date('Y-m-d'),
        'end_date'           => date('Y-m-d', strtotime('+7 days')),
        'default_ball_limit' => '120',
        'win_points'         => '2',
        'loss_points'        => '0',
        'tie_points'         => '1',
        'no_result_points'   => '1',
    ];
}

/**
 * Validate the official TOURNAMENT attributes.
 */
function validate_tournament(array $post): array
{
    $values = [
        'tournament_name'    => v_str($post, 'tournament_name'),
        'match_format'       => v_str($post, 'match_format'),
        'tournament_type'    => v_str($post, 'tournament_type'),
        'start_date'         => v_str($post, 'start_date'),
        'end_date'           => v_str($post, 'end_date'),
        'default_ball_limit' => v_str($post, 'default_ball_limit'),
        'win_points'         => v_str($post, 'win_points'),
        'loss_points'        => v_str($post, 'loss_points'),
        'tie_points'         => v_str($post, 'tie_points'),
        'no_result_points'   => v_str($post, 'no_result_points'),
    ];
    $errors = [];

    if ($values['tournament_name'] === '') {
        $errors['tournament_name'] = 'Tournament name is required.';
    } elseif (mb_strlen($values['tournament_name']) > 150) {
        $errors['tournament_name'] = 'Tournament name may not exceed 150 characters.';
    }

    if ($values['match_format'] === '') {
        $errors['match_format'] = 'Match format is required.';
    } elseif (mb_strlen($values['match_format']) > 50) {
        $errors['match_format'] = 'Match format may not exceed 50 characters.';
    }

    if ($values['tournament_type'] === '') {
        $errors['tournament_type'] = 'Tournament type is required.';
    } elseif (mb_strlen($values['tournament_type']) > 50) {
        $errors['tournament_type'] = 'Tournament type may not exceed 50 characters.';
    }

    if (!v_valid_date($values['start_date'])) {
        $errors['start_date'] = 'Enter a valid start date (YYYY-MM-DD).';
    }
    if (!v_valid_date($values['end_date'])) {
        $errors['end_date'] = 'Enter a valid end date (YYYY-MM-DD).';
    } elseif (v_valid_date($values['start_date']) && $values['end_date'] < $values['start_date']) {
        $errors['end_date'] = 'End date must be on or after the start date.';
    }

    $ballLimit = v_int($values['default_ball_limit'], 1, 65535);
    if ($ballLimit === null) {
        $errors['default_ball_limit'] = 'Ball limit must be a whole number between 1 and 65535.';
    }

    $pointFields = [
        'win_points'       => 'Win points',
        'loss_points'      => 'Loss points',
        'tie_points'       => 'Tie points',
        'no_result_points' => 'No-result points',
    ];
    $points = [];
    foreach ($pointFields as $field => $label) {
        $value = v_int($values[$field], 0, 255);
        if ($value === null) {
            $errors[$field] = $label . ' must be a whole number between 0 and 255.';
        } else {
            $points[$field] = $value;
        }
    }

    $clean = null;
    if (!$errors) {
        $clean = [
            'tournament_name'    => $values['tournament_name'],
            'match_format'       => $values['match_format'],
            'tournament_type'    => $values['tournament_type'],
            'start_date'         => $values['start_date'],
            'end_date'           => $values['end_date'],
            'default_ball_limit' => $ballLimit,
            'win_points'         => $points['win_points'],
            'loss_points'        => $points['loss_points'],
            'tie_points'         => $points['tie_points'],
            'no_result_points'   => $points['no_result_points'],
        ];
    }

    return [$values, $clean, $errors];
}

/**
 * Validate the TEAM attributes (department is optional).
 */
function validate_team(array $post): array
{
    $values = [
        'team_name'  => v_str($post, 'team_name'),
        'department' => v_str($post, 'department'),
    ];
    $errors = [];

    if ($values['team_name'] === '') {
        $errors['team_name'] = 'Team name is required.';
    } elseif (mb_strlen($values['team_name']) > 100) {
        $errors['team_name'] = 'Team name may not exceed 100 characters.';
    }

    if (mb_strlen($values['department']) > 100) {
        $errors['department'] = 'Department may not exceed 100 characters.';
    }

    $clean = null;
    if (!$errors) {
        $clean = [
            'team_name'  => $values['team_name'],
            'department' => $values['department'] === '' ? null : $values['department'],
        ];
    }

    return [$values, $clean, $errors];
}

/**
 * Validate the TEAM_ENTRY fields entered by an organizer.
 */
function validate_registration(array $post): array
{
    $values = [
        'tournament_id' => v_str($post, 'tournament_id'),
        'team_id'       => v_str($post, 'team_id'),
        'manager_name'  => v_str($post, 'manager_name'),
        'registered_at' => v_str($post, 'registered_at'),
    ];
    $errors = [];

    $tournamentId = v_int($values['tournament_id'], 1, 4294967295);
    if ($tournamentId === null) {
        $errors['tournament_id'] = 'Please select a tournament.';
    }

    $teamId = v_int($values['team_id'], 1, 4294967295);
    if ($teamId === null) {
        $errors['team_id'] = 'Please select a team.';
    }

    if ($values['manager_name'] === '') {
        $errors['manager_name'] = 'Manager name is required.';
    } elseif (mb_strlen($values['manager_name']) > 100) {
        $errors['manager_name'] = 'Manager name may not exceed 100 characters.';
    }

    $registeredAt = null;
    if (!v_valid_datetime_local($values['registered_at'])) {
        $errors['registered_at'] = 'Enter a valid registration date and time.';
    } else {
        $registeredAt = v_to_mysql_datetime($values['registered_at']);
    }

    $clean = null;
    if (!$errors) {
        $clean = [
            'tournament_id' => $tournamentId,
            'team_id'       => $teamId,
            'manager_name'  => $values['manager_name'],
            'registered_at' => $registeredAt,
        ];
    }

    return [$values, $clean, $errors];
}

/**
 * Validate the PLAYER attributes (bowling_style is optional).
 */
function validate_player(array $post): array
{
    $values = [
        'player_name'   => v_str($post, 'player_name'),
        'date_of_birth' => v_str($post, 'date_of_birth'),
        'playing_role'  => v_str($post, 'playing_role'),
        'batting_style' => v_str($post, 'batting_style'),
        'bowling_style' => v_str($post, 'bowling_style'),
    ];
    $errors = [];

    if ($values['player_name'] === '') {
        $errors['player_name'] = 'Player name is required.';
    } elseif (mb_strlen($values['player_name']) > 100) {
        $errors['player_name'] = 'Player name may not exceed 100 characters.';
    }

    if (!v_valid_date($values['date_of_birth'])) {
        $errors['date_of_birth'] = 'Enter a valid date of birth (YYYY-MM-DD).';
    } elseif ($values['date_of_birth'] > date('Y-m-d')) {
        $errors['date_of_birth'] = 'Date of birth cannot be in the future.';
    } elseif ($values['date_of_birth'] < '1900-01-01') {
        $errors['date_of_birth'] = 'Date of birth must be on or after January 1, 1900.';
    }

    if (!in_array($values['playing_role'], playing_roles(), true)) {
        $errors['playing_role'] = 'Please select a valid playing role.';
    }
    if (!in_array($values['batting_style'], batting_styles(), true)) {
        $errors['batting_style'] = 'Please select a valid batting style.';
    }
    if ($values['bowling_style'] !== '' && !in_array($values['bowling_style'], bowling_styles(), true)) {
        $errors['bowling_style'] = 'Please select a valid bowling style.';
    }

    $clean = null;
    if (!$errors) {
        $clean = [
            'player_name'   => $values['player_name'],
            'date_of_birth' => $values['date_of_birth'],
            'playing_role'  => $values['playing_role'],
            'batting_style' => $values['batting_style'],
            'bowling_style' => $values['bowling_style'] === '' ? null : $values['bowling_style'],
        ];
    }

    return [$values, $clean, $errors];
}

/**
 * Validate a SQUAD_MEMBER add request.
 */
function validate_squad_member(array $post): array
{
    $values = [
        'entry_id'      => v_str($post, 'entry_id'),
        'player_id'     => v_str($post, 'player_id'),
        'jersey_number' => v_str($post, 'jersey_number'),
        'is_captain'    => isset($post['is_captain']) && (string)$post['is_captain'] !== '0' ? '1' : '0',
    ];
    $errors = [];

    $entryId = v_int($values['entry_id'], 1, 4294967295);
    if ($entryId === null) {
        $errors['entry_id'] = 'Please select a tournament team registration.';
    }

    $playerId = v_int($values['player_id'], 1, 4294967295);
    if ($playerId === null) {
        $errors['player_id'] = 'Please select a player.';
    }

    $jersey = v_int($values['jersey_number'], 1, 999);
    if ($jersey === null) {
        $errors['jersey_number'] = 'Jersey number must be a whole number between 1 and 999.';
    }

    $clean = null;
    if (!$errors) {
        $clean = [
            'entry_id'      => $entryId,
            'player_id'     => $playerId,
            'jersey_number' => $jersey,
            'is_captain'    => $values['is_captain'] === '1' ? 1 : 0,
        ];
    }

    return [$values, $clean, $errors];
}

// =====================================================================
// Features 4–9 option lists and validators
// =====================================================================

function stage_types(): array
{
    return ['GROUP', 'LEAGUE', 'KNOCKOUT'];
}

function match_statuses(): array
{
    return ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'NO_RESULT', 'ABANDONED', 'CANCELLED'];
}

function dismissal_types(): array
{
    return ['not out', 'caught', 'bowled', 'lbw', 'run out', 'stumped', 'hit wicket', 'retired hurt', 'retired out', 'timed out'];
}

function result_types(): array
{
    return ['WIN', 'TIE', 'NO_RESULT', 'ABANDONED'];
}

function decision_methods(): array
{
    return ['BY_RUNS', 'BY_WICKETS', 'SUPER_OVER', 'SCORES_LEVEL', 'DLS', 'WALKOVER', 'NO_RESULT', 'ABANDONED'];
}

function innings_statuses(): array
{
    return ['IN_PROGRESS', 'COMPLETED'];
}

/**
 * Parse cricket overs notation (e.g. "4", "4.2", "19.5") into legal balls.
 * Fractional digit represents balls in the over (0–5).
 */
function v_overs_to_balls(string $value): ?int
{
    $s = trim($value);
    if ($s === '') {
        return null;
    }
    if (preg_match('/^\d+$/', $s)) {
        $balls = (int)$s * 6;
        return ($balls >= 0 && $balls <= 65535) ? $balls : null;
    }
    if (preg_match('/^(\d+)\.([0-5])$/', $s, $m)) {
        $balls = ((int)$m[1]) * 6 + (int)$m[2];
        return ($balls >= 0 && $balls <= 65535) ? $balls : null;
    }
    return null;
}

/**
 * Validate a TOURNAMENT_GROUP form.
 */
function validate_group(array $post): array
{
    $values = [
        'tournament_id'     => v_str($post, 'tournament_id'),
        'group_name'        => v_str($post, 'group_name'),
        'qualifying_places' => v_str($post, 'qualifying_places'),
    ];
    $errors = [];

    $tournamentId = v_int($values['tournament_id'], 1, 4294967295);
    if ($tournamentId === null) {
        $errors['tournament_id'] = 'Please select a valid tournament.';
    }
    if ($values['group_name'] === '') {
        $errors['group_name'] = 'Group name is required.';
    } elseif (mb_strlen($values['group_name']) > 50) {
        $errors['group_name'] = 'Group name may not exceed 50 characters.';
    }
    $qualifying = v_int($values['qualifying_places'], 1, 255);
    if ($qualifying === null) {
        $errors['qualifying_places'] = 'Qualifying places must be a whole number of at least 1.';
    }

    $clean = $errors ? null : [
        'tournament_id'     => $tournamentId,
        'group_name'        => $values['group_name'],
        'qualifying_places' => $qualifying,
    ];
    return [$values, $clean, $errors];
}

/**
 * Validate a TOURNAMENT_STAGE form.
 */
function validate_stage(array $post): array
{
    $values = [
        'tournament_id' => v_str($post, 'tournament_id'),
        'stage_name'    => v_str($post, 'stage_name'),
        'stage_type'    => strtoupper(v_str($post, 'stage_type')),
        'stage_order'   => v_str($post, 'stage_order'),
    ];
    $errors = [];

    $tournamentId = v_int($values['tournament_id'], 1, 4294967295);
    if ($tournamentId === null) {
        $errors['tournament_id'] = 'Please select a valid tournament.';
    }
    if ($values['stage_name'] === '') {
        $errors['stage_name'] = 'Stage name is required.';
    } elseif (mb_strlen($values['stage_name']) > 80) {
        $errors['stage_name'] = 'Stage name may not exceed 80 characters.';
    }
    if (!in_array($values['stage_type'], stage_types(), true)) {
        $errors['stage_type'] = 'Select a valid stage type (GROUP, LEAGUE, or KNOCKOUT).';
    }
    $order = v_int($values['stage_order'], 1, 65535);
    if ($order === null) {
        $errors['stage_order'] = 'Stage order must be a whole number of at least 1.';
    }

    $clean = $errors ? null : [
        'tournament_id' => $tournamentId,
        'stage_name'    => $values['stage_name'],
        'stage_type'    => $values['stage_type'],
        'stage_order'   => $order,
    ];
    return [$values, $clean, $errors];
}

/**
 * Validate a VENUE form.
 */
function validate_venue(array $post): array
{
    $values = [
        'venue_name' => v_str($post, 'venue_name'),
        'address'    => v_str($post, 'address'),
        'city'       => v_str($post, 'city'),
    ];
    $errors = [];

    if ($values['venue_name'] === '') {
        $errors['venue_name'] = 'Venue name is required.';
    } elseif (mb_strlen($values['venue_name']) > 120) {
        $errors['venue_name'] = 'Venue name may not exceed 120 characters.';
    }
    if ($values['address'] === '') {
        $errors['address'] = 'Address is required.';
    } elseif (mb_strlen($values['address']) > 200) {
        $errors['address'] = 'Address may not exceed 200 characters.';
    }
    if ($values['city'] === '') {
        $errors['city'] = 'City is required.';
    } elseif (mb_strlen($values['city']) > 80) {
        $errors['city'] = 'City may not exceed 80 characters.';
    }

    $clean = $errors ? null : $values;
    return [$values, $clean, $errors];
}

/**
 * Validate a CRICKET_MATCH + MATCH_SIDE fixture form.
 */
function validate_match(array $post): array
{
    $values = [
        'tournament_id' => v_str($post, 'tournament_id'),
        'stage_id'      => v_str($post, 'stage_id'),
        'group_id'      => v_str($post, 'group_id'),
        'venue_id'      => v_str($post, 'venue_id'),
        'match_number'  => v_str($post, 'match_number'),
        'scheduled_at'  => v_str($post, 'scheduled_at'),
        'match_status'  => strtoupper(v_str($post, 'match_status')),
        'side1_entry'   => v_str($post, 'side1_entry'),
        'side2_entry'   => v_str($post, 'side2_entry'),
    ];
    $errors = [];

    $stageId = v_int($values['stage_id'], 1, 4294967295);
    if ($stageId === null) {
        $errors['stage_id'] = 'Please select a stage.';
    }
    $groupId = null;
    if ($values['group_id'] !== '') {
        $groupId = v_int($values['group_id'], 1, 4294967295);
        if ($groupId === null) {
            $errors['group_id'] = 'Invalid group selected.';
        }
    }
    $venueId = v_int($values['venue_id'], 1, 4294967295);
    if ($venueId === null) {
        $errors['venue_id'] = 'Please select a venue.';
    }
    $matchNumber = v_int($values['match_number'], 1, 4294967295);
    if ($matchNumber === null) {
        $errors['match_number'] = 'Match number must be a whole number of at least 1.';
    }
    $scheduledAt = null;
    if (!v_valid_datetime_local($values['scheduled_at'])) {
        $errors['scheduled_at'] = 'Enter a valid match date and time.';
    } else {
        $scheduledAt = v_to_mysql_datetime($values['scheduled_at']);
    }
    if (!in_array($values['match_status'], match_statuses(), true)) {
        $errors['match_status'] = 'Please select a valid match status.';
    }
    $side1 = null;
    if ($values['side1_entry'] !== '') {
        $side1 = v_int($values['side1_entry'], 1, 4294967295);
        if ($side1 === null) {
            $errors['side1_entry'] = 'Invalid team selected for Side 1.';
        }
    }
    $side2 = null;
    if ($values['side2_entry'] !== '') {
        $side2 = v_int($values['side2_entry'], 1, 4294967295);
        if ($side2 === null) {
            $errors['side2_entry'] = 'Invalid team selected for Side 2.';
        }
    }
    if ($side1 !== null && $side2 !== null && $side1 === $side2) {
        $errors['side2_entry'] = 'Side 1 and Side 2 must be different teams.';
    }

    $clean = $errors ? null : [
        'stage_id'     => $stageId,
        'group_id'     => $groupId,
        'venue_id'     => $venueId,
        'match_number' => $matchNumber,
        'scheduled_at' => $scheduledAt,
        'match_status' => $values['match_status'],
        'side1_entry'  => $side1,
        'side2_entry'  => $side2,
    ];
    return [$values, $clean, $errors];
}

/**
 * Validate an INNINGS metadata/extras form.
 */
function validate_innings(array $post): array
{
    $values = [
        'innings_no'      => v_str($post, 'innings_no'),
        'batting_side_no' => v_str($post, 'batting_side_no'),
        'ball_limit'      => v_str($post, 'ball_limit'),
        'wide_runs'       => v_str($post, 'wide_runs') === '' ? '0' : v_str($post, 'wide_runs'),
        'no_ball_runs'    => v_str($post, 'no_ball_runs') === '' ? '0' : v_str($post, 'no_ball_runs'),
        'bye_runs'        => v_str($post, 'bye_runs') === '' ? '0' : v_str($post, 'bye_runs'),
        'leg_bye_runs'    => v_str($post, 'leg_bye_runs') === '' ? '0' : v_str($post, 'leg_bye_runs'),
        'penalty_runs'    => v_str($post, 'penalty_runs') === '' ? '0' : v_str($post, 'penalty_runs'),
        'all_out'         => isset($post['all_out']) && (string)$post['all_out'] !== '0' ? '1' : '0',
        'innings_status'  => strtoupper(v_str($post, 'innings_status') ?: 'IN_PROGRESS'),
    ];
    $errors = [];

    $inningsNo = v_int($values['innings_no'], 1, 2);
    if ($inningsNo === null) {
        $errors['innings_no'] = 'Innings number must be 1 or 2.';
    }
    $battingSide = v_int($values['batting_side_no'], 1, 2);
    if ($battingSide === null) {
        $errors['batting_side_no'] = 'Select a valid batting side (1 or 2).';
    }
    $ballLimit = v_int($values['ball_limit'], 1, 65535);
    if ($ballLimit === null) {
        $errors['ball_limit'] = 'Ball limit must be between 1 and 65535.';
    }

    $extras = [];
    foreach (['wide_runs' => 'Wides', 'no_ball_runs' => 'No balls', 'bye_runs' => 'Byes', 'leg_bye_runs' => 'Leg byes', 'penalty_runs' => 'Penalties'] as $k => $label) {
        $val = v_int($values[$k], 0, 65535);
        if ($val === null) {
            $errors[$k] = $label . ' must be a whole number (0 or higher).';
        } else {
            $extras[$k] = $val;
        }
    }
    if (!in_array($values['innings_status'], innings_statuses(), true)) {
        $errors['innings_status'] = 'Invalid innings status.';
    }

    $clean = $errors ? null : [
        'innings_no'      => $inningsNo,
        'batting_side_no' => $battingSide,
        'ball_limit'      => $ballLimit,
        'wide_runs'       => $extras['wide_runs'],
        'no_ball_runs'    => $extras['no_ball_runs'],
        'bye_runs'        => $extras['bye_runs'],
        'leg_bye_runs'    => $extras['leg_bye_runs'],
        'penalty_runs'    => $extras['penalty_runs'],
        'all_out'         => $values['all_out'] === '1' ? 1 : 0,
        'innings_status'  => $values['innings_status'],
    ];
    return [$values, $clean, $errors];
}

/**
 * Validate a BATTING_CARD row.
 */
function validate_batting_entry(array $post): array
{
    $values = [
        'innings_no'       => v_str($post, 'innings_no'),
        'player_id'        => v_str($post, 'player_id'),
        'batting_position' => v_str($post, 'batting_position'),
        'runs'             => v_str($post, 'runs') === '' ? '0' : v_str($post, 'runs'),
        'balls_faced'      => v_str($post, 'balls_faced') === '' ? '0' : v_str($post, 'balls_faced'),
        'fours'            => v_str($post, 'fours') === '' ? '0' : v_str($post, 'fours'),
        'sixes'            => v_str($post, 'sixes') === '' ? '0' : v_str($post, 'sixes'),
        'dismissal_type'   => v_str($post, 'dismissal_type'),
    ];
    $errors = [];

    $inningsNo = v_int($values['innings_no'], 1, 2);
    if ($inningsNo === null) {
        $errors['innings_no'] = 'Invalid innings number.';
    }
    $playerId = v_int($values['player_id'], 1, 4294967295);
    if ($playerId === null) {
        $errors['player_id'] = 'Please select a batter.';
    }
    $position = v_int($values['batting_position'], 1, 255);
    if ($position === null) {
        $errors['batting_position'] = 'Batting position must be a whole number (1 or higher).';
    }
    $runs = v_int($values['runs'], 0, 65535);
    if ($runs === null) {
        $errors['runs'] = 'Runs must be 0 or higher.';
    }
    $balls = v_int($values['balls_faced'], 0, 65535);
    if ($balls === null) {
        $errors['balls_faced'] = 'Balls faced must be 0 or higher.';
    }
    $fours = v_int($values['fours'], 0, 255);
    if ($fours === null) {
        $errors['fours'] = 'Fours must be 0 or higher.';
    }
    $sixes = v_int($values['sixes'], 0, 255);
    if ($sixes === null) {
        $errors['sixes'] = 'Sixes must be 0 or higher.';
    }
    if ($runs !== null && $fours !== null && $sixes !== null && ($fours * 4 + $sixes * 6) > $runs) {
        $errors['runs'] = 'Runs cannot be less than boundary runs (4×fours + 6×sixes).';
    }
    if (!in_array($values['dismissal_type'], dismissal_types(), true)) {
        $errors['dismissal_type'] = 'Select a valid dismissal type.';
    }

    $clean = $errors ? null : [
        'innings_no'       => $inningsNo,
        'player_id'        => $playerId,
        'batting_position' => $position,
        'runs'             => $runs,
        'balls_faced'      => $balls,
        'fours'            => $fours,
        'sixes'            => $sixes,
        'dismissal_type'   => $values['dismissal_type'],
    ];
    return [$values, $clean, $errors];
}

/**
 * Validate a BOWLING_CARD row. Accepts overs notation (e.g. "4.2").
 */
function validate_bowling_entry(array $post): array
{
    $values = [
        'innings_no'    => v_str($post, 'innings_no'),
        'player_id'     => v_str($post, 'player_id'),
        'overs'         => v_str($post, 'overs'),
        'runs_conceded' => v_str($post, 'runs_conceded') === '' ? '0' : v_str($post, 'runs_conceded'),
        'wickets'       => v_str($post, 'wickets') === '' ? '0' : v_str($post, 'wickets'),
    ];
    $errors = [];

    $inningsNo = v_int($values['innings_no'], 1, 2);
    if ($inningsNo === null) {
        $errors['innings_no'] = 'Invalid innings number.';
    }
    $playerId = v_int($values['player_id'], 1, 4294967295);
    if ($playerId === null) {
        $errors['player_id'] = 'Please select a bowler.';
    }
    $legalBalls = v_overs_to_balls($values['overs']);
    if ($legalBalls === null) {
        $errors['overs'] = 'Enter overs in valid cricket format (e.g. 4 or 3.4 where balls are 0–5).';
    }
    $runs = v_int($values['runs_conceded'], 0, 65535);
    if ($runs === null) {
        $errors['runs_conceded'] = 'Runs conceded must be 0 or higher.';
    }
    $wickets = v_int($values['wickets'], 0, 255);
    if ($wickets === null) {
        $errors['wickets'] = 'Wickets must be between 0 and 255.';
    }

    $clean = $errors ? null : [
        'innings_no'    => $inningsNo,
        'player_id'     => $playerId,
        'legal_balls'   => $legalBalls,
        'runs_conceded' => $runs,
        'wickets'       => $wickets,
    ];
    return [$values, $clean, $errors];
}
