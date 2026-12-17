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
