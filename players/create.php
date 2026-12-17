<?php
/**
 * Feature 3A — Register a new player.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$values = [
    'player_name'   => '',
    'date_of_birth' => '',
    'playing_role'  => '',
    'batting_style' => '',
    'bowling_style' => '',
];
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_player($_POST);

        if (!$errors && $clean !== null) {
            try {
                $stmt = db()->prepare(
                    'INSERT INTO player (player_name, date_of_birth, playing_role, batting_style, bowling_style)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $clean['player_name'],
                    $clean['date_of_birth'],
                    $clean['playing_role'],
                    $clean['batting_style'],
                    $clean['bowling_style'],
                ]);

                flash('success', 'Player “' . $clean['player_name'] . '” was registered successfully.');
                redirect('players/index.php');
            } catch (PDOException $e) {
                error_log('[CricketMS] Create player failed: ' . $e->getMessage());
                $errors['_form'] = 'The player could not be saved because of a database error. Please try again.';
            }
        }
    }
}

$formAction = url('players/create.php');
$submitLabel = 'Register player';
$cancelUrl = url('players/index.php');

$pageTitle = 'Register Player';
$activeNav = 'players';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('players/index.php')) ?>"><?= icon('arrow-left', 16) ?> Back to players</a>
        <h2>Register a new player</h2>
        <p class="page-sub">Insert a row into the PLAYER table. Squad assignments happen separately in Squad Management.</p>
    </div>
</div>

<div class="form-layout">
    <?php require __DIR__ . '/_form.php'; ?>
    <aside class="info-card">
        <span class="info-card-icon"><?= icon('info', 20) ?></span>
        <h3>Player vs. squad member</h3>
        <p>A <strong>PLAYER</strong> is a person with a name, date of birth and playing profile. It is not tied to any one team.</p>
        <p><strong>SQUAD_MEMBER</strong> links a player to a team's tournament entry (<code>entry_id</code>) and stores the jersey number and captaincy flag for that squad.</p>
        <p>This is why the same player can represent different teams in different tournaments.</p>
        <a class="text-link" href="<?= e(url('players/squad.php')) ?>">Open squad management <?= icon('chevron-right', 15) ?></a>
    </aside>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
