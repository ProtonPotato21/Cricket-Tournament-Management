<?php
/**
 * Feature 2B — Withdraw (delete) a TEAM_ENTRY registration (ADMIN only, POST + CSRF).
 *
 * SQUAD_MEMBER and GROUP_MEMBERSHIP rows depend on TEAM_ENTRY with
 * ON DELETE CASCADE, so squad members are removed together with the entry
 * (clearly warned in the confirmation). Fixture references (MATCH_SIDE,
 * MATCH_LINEUP, KNOCKOUT_SOURCE) use ON DELETE RESTRICT and block removal.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_admin();

if (!is_post()) {
    flash('error', 'Removing a registration requires a POST request from the registrations page.');
    redirect('teams/registrations.php');
}

if (!csrf_verify()) {
    flash('error', 'Your session security token was invalid. Please try again.');
    redirect('teams/registrations.php');
}

$id = v_int($_POST['entry_id'] ?? '', 1, 4294967295);
if ($id === null) {
    flash('error', 'Invalid team registration selected.');
    redirect('teams/registrations.php');
}

$pdo = db();

$stmt = $pdo->prepare(
    'SELECT te.entry_id, te.tournament_id, te.manager_name,
            tm.team_name, t.tournament_name
     FROM team_entry te
     INNER JOIN team tm ON tm.team_id = te.team_id
     INNER JOIN tournament t ON t.tournament_id = te.tournament_id
     WHERE te.entry_id = ?
     LIMIT 1'
);
$stmt->execute([$id]);
$entry = $stmt->fetch();

if (!$entry) {
    flash('error', 'The requested team registration could not be found.');
    redirect('teams/registrations.php');
}

$backUrl = 'teams/registrations.php?tournament_id=' . (int)$entry['tournament_id'];
$label = '“' . $entry['team_name'] . '” in “' . $entry['tournament_name'] . '”';

$check = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM squad_member WHERE entry_id = ?) AS squad_rows,
        (SELECT COUNT(*) FROM match_side WHERE entry_id = ?) AS side_rows,
        (SELECT COUNT(*) FROM match_lineup WHERE entry_id = ?) AS lineup_rows,
        (SELECT COUNT(*) FROM knockout_source ks
           INNER JOIN match_side ms ON ms.match_id = ks.match_id AND ms.side_no = ks.side_no
          WHERE ms.entry_id = ?) AS knockout_rows'
);
$check->execute([$id, $id, $id, $id]);
$deps = $check->fetch();

$parts = [];
if ((int)$deps['side_rows'] > 0) {
    $parts[] = (int)$deps['side_rows'] . ' fixture side ' . ((int)$deps['side_rows'] === 1 ? 'assignment' : 'assignments');
}
if ((int)$deps['lineup_rows'] > 0) {
    $parts[] = (int)$deps['lineup_rows'] . ' match lineup ' . ((int)$deps['lineup_rows'] === 1 ? 'record' : 'records');
}
if ((int)$deps['knockout_rows'] > 0) {
    $parts[] = (int)$deps['knockout_rows'] . ' knockout source ' . ((int)$deps['knockout_rows'] === 1 ? 'link' : 'links');
}

if ($parts) {
    flash('error', 'Cannot remove the registration of ' . $label . ': it is used by ' . implode(', ', $parts) . '.');
    redirect($backUrl);
}

$squadRows = (int)$deps['squad_rows'];

try {
    $delete = $pdo->prepare('DELETE FROM team_entry WHERE entry_id = ?');
    $delete->execute([$id]);

    if ($delete->rowCount() === 0) {
        // Entry disappeared between the lookup and the delete: nothing more to do.
        flash('error', 'The registration could not be found when deleting.');
    } else {
        $message = 'The registration of ' . $label . ' was removed.';
        if ($squadRows > 0) {
            $message .= ' ' . $squadRows . ' squad ' . ($squadRows === 1 ? 'member was' : 'members were') . ' also removed.';
        }
        flash('success', $message);
    }
} catch (PDOException $e) {
    error_log('[CricketMS] Remove registration failed: ' . $e->getMessage());
    if ($e->getCode() === '23000') {
        flash('error', 'Cannot remove the registration of ' . $label . ' because dependent records still reference it.');
    } else {
        flash('error', 'The registration could not be removed because of a database error.');
    }
}

redirect($backUrl);
