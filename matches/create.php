<?php
/**
 * Feature 4 — Create a new fixture (CRICKET_MATCH + 2 MATCH_SIDE rows).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$pdo = db();

$tournaments = $pdo->query('SELECT tournament_id, tournament_name, match_format FROM tournament ORDER BY start_date DESC, tournament_id DESC')->fetchAll();
$venues = $pdo->query('SELECT venue_id, venue_name, city FROM venue ORDER BY venue_name ASC')->fetchAll();

$tIds = array_map(static function (array $t): int { return (int)$t['tournament_id']; }, $tournaments);
$selectedTid = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT) ?: (isset($_POST['tournament_id']) ? (int)$_POST['tournament_id'] : 0);
if (!$selectedTid || !in_array($selectedTid, $tIds, true)) {
    $selectedTid = $tIds[0] ?? 0;
}

$stages = [];
$groups = [];
$entries = [];
if ($selectedTid) {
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
}

$values = [
    'tournament_id' => (string)$selectedTid,
    'stage_id'      => $stages ? (string)$stages[0]['stage_id'] : '',
    'group_id'      => '',
    'venue_id'      => $venues ? (string)$venues[0]['venue_id'] : '',
    'match_number'  => '1',
    'scheduled_at'  => date('Y-m-d\T14:00'),
    'match_status'  => 'SCHEDULED',
    'side1_entry'   => '',
    'side2_entry'   => '',
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid. Please try again.';
    } else {
        [$values, $clean, $errors] = validate_match($_POST);
        $values['tournament_id'] = (string)$selectedTid;

        if (!$errors && $clean !== null) {
            // Confirm stage belongs to selected tournament.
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

            $dupMatch = $pdo->prepare('SELECT match_id FROM cricket_match WHERE stage_id = ? AND match_number = ? LIMIT 1');
            $dupMatch->execute([$clean['stage_id'], $clean['match_number']]);
            if ($dupMatch->fetch()) {
                $errors['match_number'] = 'Match number ' . $clean['match_number'] . ' already exists in this stage.';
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

            if (!$errors) {
                try {
                    $pdo->beginTransaction();

                    $ins = $pdo->prepare(
                        'INSERT INTO cricket_match (stage_id, group_id, venue_id, match_number, scheduled_at, match_status)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $clean['stage_id'],
                        $clean['group_id'],
                        $clean['venue_id'],
                        $clean['match_number'],
                        $clean['scheduled_at'],
                        $clean['match_status'],
                    ]);
                    $matchId = (int)$pdo->lastInsertId();

                    $sideIns = $pdo->prepare('INSERT INTO match_side (match_id, side_no, entry_id) VALUES (?, ?, ?)');
                    $sideIns->execute([$matchId, 1, $clean['side1_entry']]);
                    $sideIns->execute([$matchId, 2, $clean['side2_entry']]);

                    $pdo->commit();
                    flash('success', 'Fixture Match #' . $clean['match_number'] . ' was scheduled.');
                    redirect('matches/index.php?tournament_id=' . $selectedTid);
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('[CricketMS] Create match failed: ' . $e->getMessage());
                    $errors['_form'] = 'The fixture could not be saved because of a database error.';
                }
            }
        }
    }
}

$pageTitle = 'Schedule Fixture';
$activeNav = 'matches';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('matches/index.php' . ($selectedTid ? '?tournament_id=' . $selectedTid : ''))) ?>"><?= icon('arrow-left', 16) ?> Back to fixtures</a>
        <h2>Schedule a match fixture</h2>
        <p class="page-sub">Creates a <code>cricket_match</code> row and its two <code>match_side</code> assignments inside one transaction.</p>
    </div>
</div>

<?php if (!$tournaments): ?>
    <div class="card"><div class="empty-state"><h3>Create a tournament first</h3><a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>">New tournament</a></div></div>
<?php else: ?>
    <div class="toolbar">
        <form method="get" action="<?= e(url('matches/create.php')) ?>" class="filter-form filter-form-wide">
            <label for="tournament_picker">Tournament</label>
            <select id="tournament_picker" name="tournament_id">
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], (string)$selectedTid) ?>>
                        <?= e($t['tournament_name']) ?> (<?= e($t['match_format']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Load tournament</button>
        </form>
    </div>

    <?php if (!$stages || !$venues): ?>
        <div class="card">
            <div class="empty-state">
                <span class="empty-icon"><?= icon('layers', 30) ?></span>
                <h3>Setup required before scheduling</h3>
                <p>You need at least one tournament stage and one venue to create a fixture.</p>
                <div class="empty-actions">
                    <?php if (!$stages): ?>
                        <a class="btn btn-primary" href="<?= e(url('groups/index.php?tournament_id=' . $selectedTid)) ?>">Add stage</a>
                    <?php endif; ?>
                    <?php if (!$venues): ?>
                        <a class="btn btn-primary" href="<?= e(url('venues/index.php')) ?>">Add venue</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php else: ?>
        <div class="form-layout">
            <?php
            $formAction = url('matches/create.php?tournament_id=' . $selectedTid);
            $submitLabel = 'Schedule fixture';
            $isEdit = false;
            require __DIR__ . '/_form.php';
            ?>
            <aside class="info-card">
                <span class="info-card-icon"><?= icon('info', 20) ?></span>
                <h3>Tips</h3>
                <p>For group matches, pick the matching group so completed results update the <strong>Points Table</strong> automatically.</p>
                <p>For knockout matches whose participants are undecided, leave Side 1 / Side 2 as <strong>To be decided</strong> and configure sources in <strong>Knockout Stage</strong>.</p>
            </aside>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
