<?php
/**
 * Shared create/edit form for TOURNAMENT (Feature 1).
 * Expects: $values, $errors, $formAction, $submitLabel, $cancelUrl.
 */
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}
$errors = $errors ?? [];
$fieldErrorCount = count(array_filter(array_keys($errors), static fn ($k) => $k !== '_form'));
?>
<?php if (!empty($errors['_form'])): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon"><?= icon('alert', 20) ?></span>
        <span class="alert-text"><?= e($errors['_form']) ?></span>
    </div>
<?php elseif ($fieldErrorCount > 0): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon"><?= icon('alert', 20) ?></span>
        <span class="alert-text">Please review the <?= $fieldErrorCount ?> highlighted <?= $fieldErrorCount === 1 ? 'field' : 'fields' ?> and try again.</span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" class="form-card">
    <?= csrf_field() ?>

    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">01</span>
            <div>
                <h3>Tournament identity</h3>
                <p>Name the competition and describe its format and category.</p>
            </div>
        </div>
        <div class="form-grid">
            <div class="field field-wide<?= isset($errors['tournament_name']) ? ' has-error' : '' ?>">
                <label for="tournament_name">Tournament name <span class="req">*</span></label>
                <input type="text" id="tournament_name" name="tournament_name" maxlength="150" required
                       value="<?= e($values['tournament_name']) ?>" placeholder="e.g. Winter T20 Cup 2026"
                       <?= isset($errors['tournament_name']) ? 'aria-invalid="true" aria-describedby="err_tournament_name"' : '' ?>>
                <?php if (isset($errors['tournament_name'])): ?><p class="field-error" id="err_tournament_name"><?= e($errors['tournament_name']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['match_format']) ? ' has-error' : '' ?>">
                <label for="match_format">Match format <span class="req">*</span></label>
                <input type="text" id="match_format" name="match_format" list="matchFormatOptions" maxlength="50" required
                       value="<?= e($values['match_format']) ?>" placeholder="T20"
                       <?= isset($errors['match_format']) ? 'aria-invalid="true" aria-describedby="err_match_format"' : '' ?>>
                <datalist id="matchFormatOptions">
                    <?php foreach (match_formats() as $format): ?><option value="<?= e($format) ?>"></option><?php endforeach; ?>
                </datalist>
                <?php if (isset($errors['match_format'])): ?><p class="field-error" id="err_match_format"><?= e($errors['match_format']) ?></p><?php else: ?><p class="field-hint">Choose a suggestion or type a custom format.</p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['tournament_type']) ? ' has-error' : '' ?>">
                <label for="tournament_type">Tournament type <span class="req">*</span></label>
                <input type="text" id="tournament_type" name="tournament_type" list="tournamentTypeOptions" maxlength="50" required
                       value="<?= e($values['tournament_type']) ?>" placeholder="Inter-Department"
                       <?= isset($errors['tournament_type']) ? 'aria-invalid="true" aria-describedby="err_tournament_type"' : '' ?>>
                <datalist id="tournamentTypeOptions">
                    <?php foreach (tournament_types() as $type): ?><option value="<?= e($type) ?>"></option><?php endforeach; ?>
                </datalist>
                <?php if (isset($errors['tournament_type'])): ?><p class="field-error" id="err_tournament_type"><?= e($errors['tournament_type']) ?></p><?php else: ?><p class="field-hint">For example inter-department, league or knockout.</p><?php endif; ?>
            </div>
        </div>
    </section>

    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">02</span>
            <div>
                <h3>Schedule &amp; playing conditions</h3>
                <p>Set the tournament window and the default innings ball limit.</p>
            </div>
        </div>
        <div class="form-grid form-grid-3">
            <div class="field<?= isset($errors['start_date']) ? ' has-error' : '' ?>">
                <label for="start_date">Start date <span class="req">*</span></label>
                <input type="date" id="start_date" name="start_date" required value="<?= e($values['start_date']) ?>"
                       <?= isset($errors['start_date']) ? 'aria-invalid="true" aria-describedby="err_start_date"' : '' ?>>
                <?php if (isset($errors['start_date'])): ?><p class="field-error" id="err_start_date"><?= e($errors['start_date']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['end_date']) ? ' has-error' : '' ?>">
                <label for="end_date">End date <span class="req">*</span></label>
                <input type="date" id="end_date" name="end_date" required value="<?= e($values['end_date']) ?>"
                       <?= isset($errors['end_date']) ? 'aria-invalid="true" aria-describedby="err_end_date"' : '' ?>>
                <?php if (isset($errors['end_date'])): ?><p class="field-error" id="err_end_date"><?= e($errors['end_date']) ?></p><?php else: ?><p class="field-hint">Must be on or after the start date.</p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['default_ball_limit']) ? ' has-error' : '' ?>">
                <label for="default_ball_limit">Default ball limit <span class="req">*</span></label>
                <input type="number" id="default_ball_limit" name="default_ball_limit" min="1" max="65535" step="1" required
                       value="<?= e($values['default_ball_limit']) ?>"
                       <?= isset($errors['default_ball_limit']) ? 'aria-invalid="true" aria-describedby="err_default_ball_limit"' : '' ?>>
                <?php if (isset($errors['default_ball_limit'])): ?><p class="field-error" id="err_default_ball_limit"><?= e($errors['default_ball_limit']) ?></p><?php else: ?><p class="field-hint">Balls per innings: T20 = 120, ODI = 300, T10 = 60.</p><?php endif; ?>
            </div>
        </div>
    </section>

    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">03</span>
            <div>
                <h3>Points rules</h3>
                <p>Points awarded to each team for a win, loss, tie or no result.</p>
            </div>
        </div>
        <div class="form-grid form-grid-4">
            <?php
            $pointFields = [
                'win_points'       => ['Win points', '2'],
                'loss_points'      => ['Loss points', '0'],
                'tie_points'       => ['Tie points', '1'],
                'no_result_points' => ['No-result points', '1'],
            ];
            foreach ($pointFields as $field => [$label, $placeholder]):
            ?>
                <div class="field<?= isset($errors[$field]) ? ' has-error' : '' ?>">
                    <label for="<?= e($field) ?>"><?= e($label) ?> <span class="req">*</span></label>
                    <input type="number" id="<?= e($field) ?>" name="<?= e($field) ?>" min="0" max="255" step="1" required
                           value="<?= e($values[$field]) ?>" placeholder="<?= e($placeholder) ?>"
                           <?= isset($errors[$field]) ? 'aria-invalid="true" aria-describedby="err_' . e($field) . '"' : '' ?>>
                    <?php if (isset($errors[$field])): ?><p class="field-error" id="err_<?= e($field) ?>"><?= e($errors[$field]) ?></p><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary">
            <?= icon('check', 18) ?> <?= e($submitLabel) ?>
        </button>
    </div>
</form>
