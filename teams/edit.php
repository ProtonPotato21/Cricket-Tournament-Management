<?php
/**
 * Feature 2A — Edit a team.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    flash('error', 'Invalid team selected.');
    redirect('teams/index.php');
}

$stmt = db()->prepare('SELECT team_id, team_name, department FROM team WHERE team_id = ? LIMIT 1');
$stmt->execute([$id]);
$team = $stmt->fetch();

if (!$team) {
    flash('error', 'The requested team could not be found.');
    redirect('teams/index.php');
}

$values = [
    'team_name'  => (string)$team['team_name'],
    'department' => (string)($team['department'] ?? ''),
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_team($_POST);

        if (!$errors && $clean !== null) {
            try {
                $update = db()->prepare('UPDATE team SET team_name = ?, department = ? WHERE team_id = ?');
                $update->execute([$clean['team_name'], $clean['department'], $id]);

                flash('success', 'Team “' . $clean['team_name'] . '” was updated successfully.');
                redirect('teams/index.php');
            } catch (PDOException $e) {
                error_log('[CricketMS] Update team failed: ' . $e->getMessage());
                $errors['_form'] = 'The team could not be updated because of a database error. Please try again.';
            }
        }
    }
}

$formAction = url('teams/edit.php?id=' . $id);
$submitLabel = 'Save changes';
$cancelUrl = url('teams/index.php');

$pageTitle = 'Edit Team';
$activeNav = 'teams';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('teams/index.php')) ?>"><?= icon('arrow-left', 16) ?> Back to teams</a>
        <h2>Edit team</h2>
        <p class="page-sub">Updating <strong><?= e($team['team_name']) ?></strong> &middot; team #<?= $id ?></p>
    </div>
</div>

<div class="form-layout">
    <?php require __DIR__ . '/_form.php'; ?>
    <aside class="info-card">
        <span class="info-card-icon"><?= icon('info', 20) ?></span>
        <h3>Good to know</h3>
        <p>Renaming a team updates every tournament registration and squad view automatically because they reference this row by <code>team_id</code>.</p>
        <?php if (is_admin()): ?>
            <a class="text-link" href="<?= e(url('teams/registrations.php')) ?>">View registrations <?= icon('chevron-right', 15) ?></a>
        <?php endif; ?>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
