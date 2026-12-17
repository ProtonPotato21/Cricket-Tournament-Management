<?php
/**
 * Feature 2B — Tournament Team Registration.
 * Inserts a TEAM_ENTRY row and respects UK(tournament_id, team_id).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$pdo = db();

$tournamentsStmt = $pdo->prepare(
    'SELECT tournament_id, tournament_name, match_format, tournament_type, start_date, end_date
     FROM tournament ORDER BY start_date DESC, tournament_id DESC'
);
$tournamentsStmt->execute();
$tournaments = $tournamentsStmt->fetchAll();

$teamsStmt = $pdo->prepare('SELECT team_id, team_name, department FROM team ORDER BY team_name ASC, team_id ASC');
$teamsStmt->execute();
$teams = $teamsStmt->fetchAll();

// Optional preselection from links such as "Register team" on a tournament/team.
$preselectTournament = (string)($_GET['tournament_id'] ?? '');
$preselectTeam = (string)($_GET['team_id'] ?? '');
$tournamentIds = array_map(static fn (array $t): string => (string)$t['tournament_id'], $tournaments);
$teamIds = array_map(static fn (array $t): string => (string)$t['team_id'], $teams);

$values = [
    'tournament_id' => in_array($preselectTournament, $tournamentIds, true) ? $preselectTournament : '',
    'team_id'       => in_array($preselectTeam, $teamIds, true) ? $preselectTeam : '',
    'manager_name'  => '',
    'registered_at' => date('Y-m-d\TH:i'),
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_registration($_POST);

        if (!$errors && $clean !== null) {
            // Verify the selected parent rows still exist.
            $tCheck = $pdo->prepare('SELECT tournament_id, tournament_name FROM tournament WHERE tournament_id = ? LIMIT 1');
            $tCheck->execute([$clean['tournament_id']]);
            $tournamentRow = $tCheck->fetch();
            if (!$tournamentRow) {
                $errors['tournament_id'] = 'The selected tournament no longer exists.';
            }

            $teamCheck = $pdo->prepare('SELECT team_id, team_name FROM team WHERE team_id = ? LIMIT 1');
            $teamCheck->execute([$clean['team_id']]);
            $teamRow = $teamCheck->fetch();
            if (!$teamRow) {
                $errors['team_id'] = 'The selected team no longer exists.';
            }

            // Respect UK(tournament_id, team_id) with a clear message before inserting.
            if (!$errors) {
                $dupCheck = $pdo->prepare('SELECT entry_id FROM team_entry WHERE tournament_id = ? AND team_id = ? LIMIT 1');
                $dupCheck->execute([$clean['tournament_id'], $clean['team_id']]);
                if ($dupCheck->fetch()) {
                    $errors['team_id'] = 'This team is already registered in the selected tournament.';
                }
            }

            if (!$errors && isset($tournamentRow, $teamRow)) {
                try {
                    $insert = $pdo->prepare(
                        'INSERT INTO team_entry (tournament_id, team_id, manager_name, registered_at)
                         VALUES (?, ?, ?, ?)'
                    );
                    $insert->execute([
                        $clean['tournament_id'],
                        $clean['team_id'],
                        $clean['manager_name'],
                        $clean['registered_at'],
                    ]);

                    flash(
                        'success',
                        '“' . $teamRow['team_name'] . '” was registered in “' . $tournamentRow['tournament_name'] . '”.'
                    );
                    redirect('teams/registrations.php?tournament_id=' . $clean['tournament_id']);
                } catch (PDOException $e) {
                    error_log('[CricketMS] Team registration failed: ' . $e->getMessage());
                    if (($e->errorInfo[1] ?? null) === 1062) {
                        $errors['team_id'] = 'This team is already registered in the selected tournament.';
                    } else {
                        $errors['_form'] = 'The registration could not be saved because of a database error. Please try again.';
                    }
                }
            }
        }
    }
}

$canRegister = count($tournaments) > 0 && count($teams) > 0;

$pageTitle = 'Register Team';
$activeNav = 'registrations';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('teams/registrations.php')) ?>"><?= icon('arrow-left', 16) ?> Back to registrations</a>
        <h2>Register a team into a tournament</h2>
        <p class="page-sub">Each registration is a new TEAM_ENTRY row. A team may enter many tournaments but only once in the same tournament.</p>
    </div>
</div>

<?php if (!$canRegister): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('clipboard', 30) ?></span>
            <h3>Setup needed before registering</h3>
            <p>You need at least one tournament and one team in the database.</p>
            <div class="empty-actions">
                <?php if (!$tournaments): ?>
                    <a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>"><?= icon('plus', 17) ?> Create tournament</a>
                <?php endif; ?>
                <?php if (!$teams): ?>
                    <a class="btn btn-primary" href="<?= e(url('teams/create.php')) ?>"><?= icon('plus', 17) ?> Create team</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="form-layout">
        <form method="post" action="<?= e(url('teams/register.php')) ?>" class="form-card">
            <?= csrf_field() ?>

            <?php if (!empty($errors['_form'])): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-icon"><?= icon('alert', 20) ?></span>
                    <span class="alert-text"><?= e($errors['_form']) ?></span>
                </div>
            <?php elseif ($errors): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-icon"><?= icon('alert', 20) ?></span>
                    <span class="alert-text">Please review the highlighted <?= count($errors) === 1 ? 'field' : 'fields' ?> and try again.</span>
                </div>
            <?php endif; ?>

            <section class="form-section">
                <div class="form-section-head">
                    <span class="section-num">01</span>
                    <div>
                        <h3>Registration details</h3>
                        <p>Pick the tournament and team, then record who manages the entry.</p>
                    </div>
                </div>
                <div class="form-grid">
                    <div class="field field-wide<?= isset($errors['tournament_id']) ? ' has-error' : '' ?>">
                        <label for="tournament_id">Tournament <span class="req">*</span></label>
                        <select id="tournament_id" name="tournament_id" required
                                <?= isset($errors['tournament_id']) ? 'aria-invalid="true" aria-describedby="err_tournament_id"' : '' ?>>
                            <option value="">Select a tournament…</option>
                            <?php foreach ($tournaments as $t): ?>
                                <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], $values['tournament_id']) ?>>
                                    <?= e($t['tournament_name']) ?> — <?= e($t['match_format']) ?> (<?= e(format_date($t['start_date'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['tournament_id'])): ?><p class="field-error" id="err_tournament_id"><?= e($errors['tournament_id']) ?></p><?php endif; ?>
                    </div>

                    <div class="field<?= isset($errors['team_id']) ? ' has-error' : '' ?>">
                        <label for="team_id">Team <span class="req">*</span></label>
                        <select id="team_id" name="team_id" required
                                <?= isset($errors['team_id']) ? 'aria-invalid="true" aria-describedby="err_team_id"' : '' ?>>
                            <option value="">Select a team…</option>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?= (int)$team['team_id'] ?>"<?= selected((string)$team['team_id'], $values['team_id']) ?>>
                                    <?= e($team['team_name']) ?><?= $team['department'] ? ' — ' . e($team['department']) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['team_id'])): ?><p class="field-error" id="err_team_id"><?= e($errors['team_id']) ?></p><?php else: ?><p class="field-hint">A team can only be registered once in the same tournament.</p><?php endif; ?>
                    </div>

                    <div class="field<?= isset($errors['manager_name']) ? ' has-error' : '' ?>">
                        <label for="manager_name">Manager name <span class="req">*</span></label>
                        <input type="text" id="manager_name" name="manager_name" maxlength="100" required
                               value="<?= e($values['manager_name']) ?>" placeholder="e.g. Rafiq Ahmed"
                               <?= isset($errors['manager_name']) ? 'aria-invalid="true" aria-describedby="err_manager_name"' : '' ?>>
                        <?php if (isset($errors['manager_name'])): ?><p class="field-error" id="err_manager_name"><?= e($errors['manager_name']) ?></p><?php endif; ?>
                    </div>

                    <div class="field<?= isset($errors['registered_at']) ? ' has-error' : '' ?>">
                        <label for="registered_at">Registration timestamp <span class="req">*</span></label>
                        <input type="datetime-local" id="registered_at" name="registered_at" required
                               value="<?= e($values['registered_at']) ?>"
                               <?= isset($errors['registered_at']) ? 'aria-invalid="true" aria-describedby="err_registered_at"' : '' ?>>
                        <?php if (isset($errors['registered_at'])): ?><p class="field-error" id="err_registered_at"><?= e($errors['registered_at']) ?></p><?php else: ?><p class="field-hint">Defaults to now; adjust if recording a past registration.</p><?php endif; ?>
                    </div>
                </div>
            </section>

            <div class="form-actions">
                <a class="btn btn-secondary" href="<?= e(url('teams/registrations.php')) ?>">Cancel</a>
                <button type="submit" class="btn btn-primary"><?= icon('user-plus', 18) ?> Register team</button>
            </div>
        </form>

        <aside class="info-card">
            <span class="info-card-icon"><?= icon('info', 20) ?></span>
            <h3>What gets saved?</h3>
            <p>One row is inserted into <strong>TEAM_ENTRY</strong>: <code>entry_id</code> is generated automatically, and <code>tournament_id</code> + <code>team_id</code> are foreign keys to the selected records.</p>
            <p>A unique key on <code>(tournament_id, team_id)</code> enforces that the same team cannot register twice in one tournament.</p>
            <p>Squad members are attached to this <code>entry_id</code>, so the same player can represent different teams in different tournaments.</p>
            <a class="text-link" href="<?= e(url('players/squad.php')) ?>">Manage squads <?= icon('chevron-right', 15) ?></a>
        </aside>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
