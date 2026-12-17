<?php
/**
 * Feature 1 — Delete a tournament (ADMIN only, POST + CSRF).
 * Deletion is refused while dependent TEAM_ENTRY, TOURNAMENT_GROUP or
 * TOURNAMENT_STAGE records exist (FKs also use ON DELETE RESTRICT).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_admin();

if (!is_post()) {
    flash('error', 'Deleting a tournament requires a POST request from the tournament list.');
    redirect('tournaments/index.php');
}

if (!csrf_verify()) {
    flash('error', 'Your session security token was invalid. Please try again.');
    redirect('tournaments/index.php');
}

$id = v_int($_POST['tournament_id'] ?? '', 1, 4294967295);
if ($id === null) {
    flash('error', 'Invalid tournament selected.');
    redirect('tournaments/index.php');
}

$pdo = db();

$stmt = $pdo->prepare('SELECT tournament_id, tournament_name FROM tournament WHERE tournament_id = ? LIMIT 1');
$stmt->execute([$id]);
$tournament = $stmt->fetch();

if (!$tournament) {
    flash('error', 'The requested tournament could not be found.');
    redirect('tournaments/index.php');
}

// Check dependants first to give a helpful, specific message.
$check = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM team_entry WHERE tournament_id = ?) AS entries,
        (SELECT COUNT(*) FROM tournament_group WHERE tournament_id = ?) AS groups_count,
        (SELECT COUNT(*) FROM tournament_stage WHERE tournament_id = ?) AS stages_count'
);
$check->execute([$id, $id, $id]);
$deps = $check->fetch();

$entries = (int)$deps['entries'];
$groups = (int)$deps['groups_count'];
$stages = (int)$deps['stages_count'];

if ($entries > 0 || $groups > 0 || $stages > 0) {
    $parts = [];
    if ($entries > 0) {
        $parts[] = $entries . ' team ' . ($entries === 1 ? 'registration' : 'registrations');
    }
    if ($groups > 0) {
        $parts[] = $groups . ' ' . ($groups === 1 ? 'group' : 'groups');
    }
    if ($stages > 0) {
        $parts[] = $stages . ' ' . ($stages === 1 ? 'stage' : 'stages');
    }
    flash('error', 'Cannot delete “' . $tournament['tournament_name'] . '”: it still has ' . implode(', ', $parts) . '. Remove those dependent records first.');
    redirect('tournaments/index.php');
}

try {
    $delete = $pdo->prepare('DELETE FROM tournament WHERE tournament_id = ?');
    $delete->execute([$id]);

    if ($delete->rowCount() === 0) {
        flash('error', 'The tournament could not be found when deleting.');
    } else {
        flash('success', 'Tournament “' . $tournament['tournament_name'] . '” was deleted.');
    }
} catch (PDOException $e) {
    error_log('[CricketMS] Delete tournament failed: ' . $e->getMessage());
    if ($e->getCode() === '23000') {
        flash('error', 'Cannot delete “' . $tournament['tournament_name'] . '” because dependent records still reference it.');
    } else {
        flash('error', 'The tournament could not be deleted because of a database error.');
    }
}

redirect('tournaments/index.php');
