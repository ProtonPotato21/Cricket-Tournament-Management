<?php
/**
 * Feature 1 — Create a tournament.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$values = tournament_form_defaults();
$errors = [];

if (is_post()) {
    if (!csrf_verify()) {
        $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
    } else {
        [$values, $clean, $errors] = validate_tournament($_POST);

        if (!$errors && $clean !== null) {
            try {
                $stmt = db()->prepare(
                    'INSERT INTO tournament
                        (tournament_name, match_format, tournament_type, start_date, end_date,
                         default_ball_limit, win_points, loss_points, tie_points, no_result_points, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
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
                    current_user_id(),
                ]);

                flash('success', 'Tournament “' . $clean['tournament_name'] . '” was created successfully.');
                redirect('tournaments/index.php');
            } catch (PDOException $e) {
                error_log('[CricketMS] Create tournament failed: ' . $e->getMessage());
                $errors['_form'] = 'The tournament could not be saved because of a database error. Please check the values and try again.';
            }
        }
    }
}

$formAction = url('tournaments/create.php');
$submitLabel = 'Create tournament';
$cancelUrl = url('tournaments/index.php');

$pageTitle = 'New Tournament';
$activeNav = 'tournaments';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <a class="back-link" href="<?= e(url('tournaments/index.php')) ?>"><?= icon('arrow-left', 16) ?> Back to tournaments</a>
        <h2>Create a tournament</h2>
        <p class="page-sub">Fill in the official TOURNAMENT attributes. All fields are validated on the server before the SQL INSERT runs.</p>
    </div>
</div>

<?php require __DIR__ . '/_form.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
