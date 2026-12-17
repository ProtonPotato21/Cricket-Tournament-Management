<?php
/**
 * Feature 1 — Edit an existing tournament.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    flash('error', 'Invalid tournament selected.');
    redirect('tournaments/index.php');
}

$stmt = db()->prepare('SELECT * FROM tournament WHERE tournament_id = ? LIMIT 1');
$stmt->execute([$id]);
$tournament = $stmt->fetch();

if (!$tournament) {
    flash('error', 'The requested tournament could not be found.');
    redirect('tournaments/index.php');
}

$values = [
    'tournament_name'    => (string)$tournament['tournament_name'],
    'match_format'       => (string)$tournament['match_format'],
    'tournament_type'    => (string)$tournament['tournament_type'],
    'start_date'         => (string)$tournament['start_date'],
    'end_date'           => (string)$tournament['end_date'],
    'default_ball_limit' => (string)$tournament['default_ball_limit'],
    'win_points'         => (string)$tournament['win_points'],
    'loss_points'        => (string)$tournament['loss_points'],
    'tie_points'         => (string)$tournament['tie_points'],
    'no_result_points'   => (string)$tournament['no_result_points'],
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_tournament($_POST);

        if (!$errors && $clean !== null) {
            try {
                $update = db()->prepare(
                    'UPDATE tournament
                     SET tournament_name = ?, match_format = ?, tournament_type = ?,
                         start_date = ?, end_date = ?, default_ball_limit = ?,
                         win_points = ?, loss_points = ?, tie_points = ?, no_result_points = ?
                     WHERE tournament_id = ?'
                );
                $update->execute([
                    $clean['tournament_name'],
                    $clean['match_format'],
                    $clean['tournament_type'],
                    $clean['start_date'],
                    $clean['end_date'],
                    $clean['default_ball_limit'],
                    $clean['win_points'],
                    $clean['loss_points'],
                    $clean['tie_points'],
                    $clean['no_result_points'],
                    $id,
                ]);

                flash('success', 'Tournament “' . $clean['tournament_name'] . '” was updated successfully.');
                redirect('tournaments/index.php');
            } catch (PDOException $e) {
                error_log('[CricketMS] Update tournament failed: ' . $e->getMessage());
                $errors['_form'] = 'The tournament could not be updated because of a database error. Please review the values and try again.';
            }
        }
    }
}

$formAction = url('tournaments/edit.php?id=' . $id);
$submitLabel = 'Save changes';
$cancelUrl = url('tournaments/index.php');

$pageTitle = 'Edit Tournament';
$activeNav = 'tournaments';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('tournaments/index.php')) ?>"><?= icon('arrow-left', 16) ?> Back to tournaments</a>
        <h2>Edit tournament</h2>
        <p class="page-sub">Updating <strong><?= e($tournament['tournament_name']) ?></strong> &middot; record #<?= (int)$tournament['tournament_id'] ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('tournaments/view.php?id=' . $id)) ?>"><?= icon('eye', 17) ?> View details</a>
    </div>
</div>

<?php require __DIR__ . '/_form.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
