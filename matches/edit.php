<?php
/**
 * Feature 4 — Edit an existing fixture and its match_side assignments.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$pdo = db();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    flash('error', 'Invalid fixture selected.');
    redirect('matches/index.php');
}

$mStmt = $pdo->prepare(
    'SELECT m.*, s.tournament_id, t.tournament_name
     FROM cricket_match m
     INNER JOIN tournament_stage s ON s.stage_id = m.stage_id
     INNER JOIN tournament t ON t.tournament_id = s.tournament_id
     WHERE m.match_id = ? LIMIT 1'
);
$mStmt->execute([$id]);
$match = $mStmt->fetch();

if (!$match) {
    flash('error', 'Fixture not found.');
    redirect('matches/index.php');
}

$selectedTid = (int)$match['tournament_id'];

$sideStmt = $pdo->prepare('SELECT side_no, entry_id FROM match_side WHERE match_id = ?');
$sideStmt->execute([$id]);
$existingSides = [1 => '', 2 => ''];
foreach ($sideStmt->fetchAll() as $s) {
    $existingSides[(int)$s['side_no']] = $s['entry_id'] !== null ? (string)$s['entry_id'] : '';
}

$sStmt = $pdo->prepare('SELECT stage_id, stage_name, stage_type, stage_order FROM tournament_stage WHERE tournament_id = ? ORDER BY stage_order ASC');
$sStmt->execute([$selectedTid]);
$stages = $sStmt->fetchAll();

$gStmt = $pdo->prepare('SELECT group_id, group_name FROM tournament_group WHERE tournament_id = ? ORDER BY group_name ASC');
$gStmt->execute([$selectedTid]);
$groups = $gStmt->fetchAll();

$eStmt = $pdo->prepare(
    'SELECT te.entry_id, tm.team_name FROM team_entry te
     INNER JOIN team tm ON tm.team_id = te.team_id
     WHERE te.tournament_id = ? ORDER BY tm.team_name ASC'
);
$eStmt->execute([$selectedTid]);
$entries = $eStmt->fetchAll();

$venues = $pdo->query('SELECT venue_id, venue_name, city FROM venue ORDER BY venue_name ASC')->fetchAll();

$values = [
    'tournament_id' => (string)$selectedTid,
    'stage_id'      => (string)$match['stage_id'],
    'group_id'      => $match['group_id'] !== null ? (string)$match['group_id'] : '',
    'venue_id'      => (string)$match['venue_id'],
    'match_number'  => (string)$match['match_number'],
    'scheduled_at'  => to_datetime_local((string)$match['scheduled_at']),
    'match_status'  => (string)$match['match_status'],
    'side1_entry'   => $existingSides[1],
    'side2_entry'   => $existingSides[2],
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid. Please try again.';
    } else {
        [$values, $clean, $errors] = validate_match($_POST);
        $values['tournament_id'] = (string)$selectedTid;

        if (!$errors && $clean !== null) {
            // Stage, group and teams must belong to this match's tournament.
            $stCheck = $pdo->prepare('SELECT stage_id FROM tournament_stage WHERE stage_id = ? AND tournament_id = ? LIMIT 1');
            $stCheck->execute([$clean['stage_id'], $selectedTid]);
            if (!$stCheck->fetch()) {
                $errors['stage_id'] = 'The selected stage does not belong to this tournament.';
            }

            if ($clean['group_id'] !== null) {
                $grCheck = $pdo->prepare('SELECT group_id FROM tournament_group WHERE group_id = ? AND tournament_id = ? LIMIT 1');
                $grCheck->execute([$clean['group_id'], $selectedTid]);
                if (!$grCheck->fetch()) {
                    $errors['group_id'] = 'The selected group does not belong to this tournament.';
                }
            }

            foreach (['side1_entry' => $clean['side1_entry'], 'side2_entry' => $clean['side2_entry']] as $fld => $eid) {
                if ($eid !== null) {
                    $enCheck = $pdo->prepare('SELECT entry_id FROM team_entry WHERE entry_id = ? AND tournament_id = ? LIMIT 1');
                    $enCheck->execute([$eid, $selectedTid]);
                    if (!$enCheck->fetch()) {
                        $errors[$fld] = 'Selected team is not registered in this tournament.';
                    }
                }
            }

            $dup = $pdo->prepare('SELECT match_id FROM cricket_match WHERE stage_id = ? AND match_number = ? AND match_id <> ? LIMIT 1');
            $dup->execute([$clean['stage_id'], $clean['match_number'], $id]);
            if ($dup->fetch()) {
                $errors['match_number'] = 'Match number ' . $clean['match_number'] . ' already exists in this stage.';
            }

            if (!$errors) {
                try {
                    $pdo->beginTransaction();

                    $upd = $pdo->prepare(
                        'UPDATE cricket_match
                         SET stage_id = ?, group_id = ?, venue_id = ?, match_number = ?, scheduled_at = ?, match_status = ?
                         WHERE match_id = ?'
                    );
                    $upd->execute([
                        $clean['stage_id'],
                        $clean['group_id'],
                        $clean['venue_id'],
                        $clean['match_number'],
                        $clean['scheduled_at'],
                        $clean['match_status'],
                        $id,
                    ]);

                    $sideUpd = $pdo->prepare(
                        'INSERT INTO match_side (match_id, side_no, entry_id) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE entry_id = VALUES(entry_id)'
                    );
                    $sideUpd->execute([$id, 1, $clean['side1_entry']]);
                    $sideUpd->execute([$id, 2, $clean['side2_entry']]);

                    $pdo->commit();
                    flash('success', 'Fixture updated successfully.');
                    redirect('matches/index.php?tournament_id=' . $selectedTid);
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('[CricketMS] Update match failed: ' . $e->getMessage());
                    $errors['_form'] = 'The fixture could not be updated because of a database error.';
                }
            }
        }
    }
}

$pageTitle = 'Edit Fixture';
$activeNav = 'matches';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('matches/index.php?tournament_id=' . $selectedTid)) ?>"><?= icon('arrow-left', 16) ?> Back to fixtures</a>
        <h2>Edit fixture &middot; <?= e($match['tournament_name']) ?></h2>
        <p class="page-sub">Match #<?= (int)$match['match_number'] ?> (ID <?= (int)$id ?>)</p>
    </div>
    <?php if ($existingSides[1] !== '' && $existingSides[2] !== ''): ?>
        <div class="page-actions">
            <a class="btn btn-primary" href="<?= e(url('matches/score.php?id=' . $id)) ?>"><?= icon('target', 17) ?> Enter scores</a>
        </div>
    <?php endif; ?>
</div>

<div class="form-layout">
    <?php
    $formAction = url('matches/edit.php?id=' . $id);
    $submitLabel = 'Save changes';
    $isEdit = true;
    require __DIR__ . '/_form.php';
    ?>
    <aside class="info-card">
        <span class="info-card-icon"><?= icon('info', 20) ?></span>
        <h3>Fixture notes</h3>
        <p>Changing sides on a match that already has innings data should be done carefully so scorecards stay aligned.</p>
        <a class="text-link" href="<?= e(url('matches/score.php?id=' . $id)) ?>">Open scoring page <?= icon('chevron-right', 15) ?></a>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
