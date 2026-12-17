<?php
/**
 * Feature 3A — Delete a player (ADMIN only, POST + CSRF).
 * Refused while SQUAD_MEMBER, MATCH_LINEUP, BATTING_CARD or BOWLING_CARD
 * rows reference the player (ON DELETE RESTRICT).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_admin();

if (!is_post()) {
    flash('error', 'Deleting a player requires a POST request from the player list.');
    redirect('players/index.php');
}

if (!csrf_verify()) {
    flash('error', 'Your session security token was invalid. Please try again.');
    redirect('players/index.php');
}

$id = v_int($_POST['player_id'] ?? '', 1, 4294967295);
if ($id === null) {
    flash('error', 'Invalid player selected.');
    redirect('players/index.php');
}

$pdo = db();
$stmt = $pdo->prepare('SELECT player_id, player_name FROM player WHERE player_id = ? LIMIT 1');
$stmt->execute([$id]);
$player = $stmt->fetch();

if (!$player) {
    flash('error', 'The requested player could not be found.');
    redirect('players/index.php');
}

$check = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM squad_member WHERE player_id = ?) AS squad_rows,
        (SELECT COUNT(*) FROM match_lineup WHERE player_id = ?) AS lineup_rows,
        (SELECT COUNT(*) FROM batting_card WHERE player_id = ?) AS batting_rows,
        (SELECT COUNT(*) FROM bowling_card WHERE player_id = ?) AS bowling_rows'
);
$check->execute([$id, $id, $id, $id]);
$deps = $check->fetch();

$parts = [];
if ((int)$deps['squad_rows'] > 0) {
    $parts[] = (int)$deps['squad_rows'] . ' squad ' . ((int)$deps['squad_rows'] === 1 ? 'assignment' : 'assignments');
}
if ((int)$deps['lineup_rows'] > 0) {
    $parts[] = (int)$deps['lineup_rows'] . ' match lineup ' . ((int)$deps['lineup_rows'] === 1 ? 'record' : 'records');
}
if ((int)$deps['batting_rows'] > 0) {
    $parts[] = (int)$deps['batting_rows'] . ' batting ' . ((int)$deps['batting_rows'] === 1 ? 'card' : 'cards');
}
if ((int)$deps['bowling_rows'] > 0) {
    $parts[] = (int)$deps['bowling_rows'] . ' bowling ' . ((int)$deps['bowling_rows'] === 1 ? 'card' : 'cards');
}

if ($parts) {
    flash('error', 'Cannot delete “' . $player['player_name'] . '”: the player is referenced by ' . implode(', ', $parts) . '. Remove those dependent records first.');
    redirect('players/index.php');
}

try {
    $delete = $pdo->prepare('DELETE FROM player WHERE player_id = ?');
    $delete->execute([$id]);

    if ($delete->rowCount() === 0) {
        flash('error', 'The player could not be found when deleting.');
    } else {
        flash('success', 'Player “' . $player['player_name'] . '” was deleted.');
    }
} catch (PDOException $e) {
    error_log('[CricketMS] Delete player failed: ' . $e->getMessage());
    if ($e->getCode() === '23000') {
        flash('error', 'Cannot delete “' . $player['player_name'] . '” because dependent records still reference it.');
    } else {
        flash('error', 'The player could not be deleted because of a database error.');
    }
}

redirect('players/index.php');
