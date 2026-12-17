<?php
/**
 * Feature 3A — Edit a player.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    flash('error', 'Invalid player selected.');
    redirect('players/index.php');
}

$stmt = db()->prepare(
    'SELECT player_id, player_name, date_of_birth, playing_role, batting_style, bowling_style
     FROM player WHERE player_id = ? LIMIT 1'
);
$stmt->execute([$id]);
$player = $stmt->fetch();

if (!$player) {
    flash('error', 'The requested player could not be found.');
    redirect('players/index.php');
}

$values = [
    'player_name'   => (string)$player['player_name'],
    'date_of_birth' => (string)$player['date_of_birth'],
    'playing_role'  => (string)$player['playing_role'],
    'batting_style' => (string)$player['batting_style'],
    'bowling_style' => (string)($player['bowling_style'] ?? ''),
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_player($_POST);

        // Keep existing values selectable even if they were imported outside the standard lists.
        if (isset($errors['playing_role']) && $values['playing_role'] === (string)$player['playing_role']) {
            unset($errors['playing_role']);
        }
        if (isset($errors['batting_style']) && $values['batting_style'] === (string)$player['batting_style']) {
            unset($errors['batting_style']);
        }
        if (isset($errors['bowling_style']) && $values['bowling_style'] === (string)($player['bowling_style'] ?? '')) {
            unset($errors['bowling_style']);
        }
        if (!$errors && $clean === null) {
            $clean = [
                'player_name'   => $values['player_name'],
                'date_of_birth' => $values['date_of_birth'],
                'playing_role'  => $values['playing_role'],
                'batting_style' => $values['batting_style'],
                'bowling_style' => $values['bowling_style'] === '' ? null : $values['bowling_style'],
            ];
        }

        if (!$errors && $clean !== null) {
            try {
                $update = db()->prepare(
                    'UPDATE player
                     SET player_name = ?, date_of_birth = ?, playing_role = ?, batting_style = ?, bowling_style = ?
                     WHERE player_id = ?'
                );
                $update->execute([
                    $clean['player_name'],
                    $clean['date_of_birth'],
                    $clean['playing_role'],
                    $clean['batting_style'],
                    $clean['bowling_style'],
                    $id,
                ]);

                flash('success', 'Player “' . $clean['player_name'] . '” was updated successfully.');
                redirect('players/index.php');
            } catch (PDOException $e) {
                error_log('[CricketMS] Update player failed: ' . $e->getMessage());
                $errors['_form'] = 'The player could not be updated because of a database error. Please try again.';
            }
        }
    }
}

$formAction = url('players/edit.php?id=' . $id);
$submitLabel = 'Save changes';
$cancelUrl = url('players/index.php');

$pageTitle = 'Edit Player';
$activeNav = 'players';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('players/index.php')) ?>"><?= icon('arrow-left', 16) ?> Back to players</a>
        <h2>Edit player</h2>
        <p class="page-sub">Updating <strong><?= e($player['player_name']) ?></strong> &middot; player #<?= $id ?></p>
    </div>
</div>

<div class="form-layout">
    <?php require __DIR__ . '/_form.php'; ?>
    <aside class="info-card">
        <span class="info-card-icon"><?= icon('info', 20) ?></span>
        <h3>One profile, many squads</h3>
        <p>Changes to a player's name or role appear everywhere the player is listed because squads and scorecards reference the same <code>player_id</code>.</p>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
