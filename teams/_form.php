<?php
/**
 * Shared create/edit form for TEAM (Feature 2A).
 * Expects: $values, $errors, $formAction, $submitLabel, $cancelUrl.
 */
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}
$errors = $errors ?? [];
?>
<?php if (!empty($errors['_form'])): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon"><?= icon('alert', 20) ?></span>
        <span class="alert-text"><?= e($errors['_form']) ?></span>
    </div>
<?php elseif ($errors): ?>
    <div class="alert alert-error" role="alert">
        <span class="alert-icon"><?= icon('alert', 20) ?></span>
        <span class="alert-text">Please review the highlighted field and try again.</span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" class="form-card">
    <?= csrf_field() ?>
    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">01</span>
            <div>
                <h3>Team identity</h3>
                <p>A team is a permanent entity. Registering it into a tournament creates a separate TEAM_ENTRY record.</p>
            </div>
        </div>
        <div class="form-grid">
            <div class="field field-wide<?= isset($errors['team_name']) ? ' has-error' : '' ?>">
                <label for="team_name">Team name <span class="req">*</span></label>
                <input type="text" id="team_name" name="team_name" maxlength="100" required
                       value="<?= e($values['team_name']) ?>" placeholder="e.g. Northern Warriors"
                       <?= isset($errors['team_name']) ? 'aria-invalid="true" aria-describedby="err_team_name"' : '' ?>>
                <?php if (isset($errors['team_name'])): ?><p class="field-error" id="err_team_name"><?= e($errors['team_name']) ?></p><?php endif; ?>
            </div>

            <div class="field field-wide<?= isset($errors['department']) ? ' has-error' : '' ?>">
                <label for="department">Department <span class="optional">optional</span></label>
                <input type="text" id="department" name="department" maxlength="100"
                       value="<?= e($values['department']) ?>" placeholder="e.g. Computer Science & Engineering"
                       <?= isset($errors['department']) ? 'aria-invalid="true" aria-describedby="err_department"' : '' ?>>
                <?php if (isset($errors['department'])): ?><p class="field-error" id="err_department"><?= e($errors['department']) ?></p><?php else: ?><p class="field-hint">Leave blank if the team is not tied to a department.</p><?php endif; ?>
            </div>
        </div>
    </section>

    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= icon('check', 18) ?> <?= e($submitLabel) ?></button>
    </div>
</form>
