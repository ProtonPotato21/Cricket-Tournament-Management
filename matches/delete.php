<?php
/**
 * Feature 4 — Delete a fixture (ADMIN only, POST + CSRF).
 * Blocked if referenced as knockout_source.source_match_id (ON DELETE RESTRICT).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_admin();

if (!is_post()) {
    flash('error', 'Deleting a fixture requires a POST request.');
    redirect('matches/index.php');
}

if (!csrf_verify()) {
    flash('error', 'Your session security token was invalid. Please try again.');
    redirect('matches/index.php');
}

$id = v_int($_POST['match_id'] ?? '', 1, 4294967295);
if ($id === null) {
    flash('error', 'Invalid fixture selected.');
    redirect('matches/index.php');
}

$pdo = db();
$stmt = $pdo->prepare(
    'SELECT m.match_id, m.match_number, s.tournament_id
     FROM cricket_match m
     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
     WHERE m.match_id = ? LIMIT 1'
);
$stmt->execute([$id]);
$match = $stmt->fetch();

if (!$match) {
    flash('error', 'Fixture not found.');
    redirect('matches/index.php');
}

$backUrl = 'matches/index.php?tournament_id=' . (int)$match['tournament_id'];

$ksCheck = $pdo->prepare('SELECT COUNT(*) FROM knockout_source WHERE source_match_id = ?');
$ksCheck->execute([$id]);
if ((int)$ksCheck->fetchColumn() > 0) {
    flash('error', 'Cannot delete this match: a later knockout fixture depends on its winner via knockout_source.');
    redirect($backUrl);
}

try {
    $del = $pdo->prepare('DELETE FROM cricket_match WHERE match_id = ?');
    $del->execute([$id]);
    flash('success', 'Fixture Match #' . (int)$match['match_number'] . ' and its associated records were deleted.');
} catch (PDOException $e) {
    error_log('[CricketMS] Delete match failed: ' . $e->getMessage());
    flash('error', 'Could not delete fixture due to a database constraint.');
}

redirect($backUrl);
