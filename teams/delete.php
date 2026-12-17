<?php
/**
 * Feature 2A — Delete a team (ADMIN only, POST + CSRF).
 * Refused while TEAM_ENTRY rows reference the team (ON DELETE RESTRICT).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_admin();

if (!is_post()) {
    flash('error', 'Deleting a team requires a POST request from the team list.');
    redirect('teams/index.php');
}

if (!csrf_verify()) {
    flash('error', 'Your session security token was invalid. Please try again.');
    redirect('teams/index.php');
}

$id = v_int($_POST['team_id'] ?? '', 1, 4294967295);
if ($id === null) {
    flash('error', 'Invalid team selected.');
    redirect('teams/index.php');
}

$pdo = db();
$stmt = $pdo->prepare('SELECT team_id, team_name FROM team WHERE team_id = ? LIMIT 1');
$stmt->execute([$id]);
$team = $stmt->fetch();

if (!$team) {
    flash('error', 'The requested team could not be found.');
    redirect('teams/index.php');
}

$check = $pdo->prepare('SELECT COUNT(*) AS entries FROM team_entry WHERE team_id = ?');
$check->execute([$id]);
$entries = (int)$check->fetchColumn();

if ($entries > 0) {
    flash('error', 'Cannot delete “' . $team['team_name'] . '”: the team is registered in ' . $entries . ' tournament ' . ($entries === 1 ? 'entry' : 'entries') . '. Remove its team registration(s) first.');
    redirect('teams/index.php');
}

try {
    $delete = $pdo->prepare('DELETE FROM team WHERE team_id = ?');
    $delete->execute([$id]);

    if ($delete->rowCount() === 0) {
        flash('error', 'The team could not be found when deleting.');
    } else {
        flash('success', 'Team “' . $team['team_name'] . '” was deleted.');
    }
} catch (PDOException $e) {
    error_log('[CricketMS] Delete team failed: ' . $e->getMessage());
    if ($e->getCode() === '23000') {
        flash('error', 'Cannot delete “' . $team['team_name'] . '” because dependent records still reference it.');
    } else {
        flash('error', 'The team could not be deleted because of a database error.');
    }
}

redirect('teams/index.php');
