<?php
/**
 * Feature 2A — Create a team.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$values = ['team_name' => '', 'department' => ''];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_team($_POST);

        if (!$errors && $clean !== null) {
            try {
                $stmt = db()->prepare('INSERT INTO team (team_name, department) VALUES (?, ?)');
                $stmt->execute([$clean['team_name'], $clean['department']]);

                flash('success', 'Team “' . $clean['team_name'] . '” was created successfully.');
                redirect('teams/index.php');
            } catch (PDOException $e) {
                error_log('[CricketMS] Create team failed: ' . $e->getMessage());
                $errors['_form'] = 'The team could not be saved because of a database error. Please try again.';
            }
        }
    }
}

$formAction = url('teams/create.php');
$submitLabel = 'Create team';
$cancelUrl = url('teams/index.php');

$pageTitle = 'New Team';
$activeNav = 'teams';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('teams/index.php')) ?>"><?= icon('arrow-left', 16) ?> Back to teams</a>
        <h2>Create a team</h2>
        <p class="page-sub">Add a team to the TEAM table. It can then be registered into one or more tournaments.</p>
    </div>
</div>

<div class="form-layout">
    <?php require __DIR__ . '/_form.php'; ?>
    <aside class="info-card">
        <span class="info-card-icon"><?= icon('info', 20) ?></span>
        <h3>Team vs. registration</h3>
        <p>A <strong>TEAM</strong> stores the team name and optional department. Registering the team into a tournament creates a separate <strong>TEAM_ENTRY</strong> row with a manager name and timestamp.</p>
        <p>The same team can be registered into several different tournaments, but only once per tournament.</p>
        <a class="text-link" href="<?= e(url('teams/register.php')) ?>">Register a team <?= icon('chevron-right', 15) ?></a>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
