<?php
/**
 * Shared create/edit form for PLAYER (Feature 3A).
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
        <span class="alert-text">Please review the <?= count($errors) ?> highlighted <?= count($errors) === 1 ? 'field' : 'fields' ?> and try again.</span>
    </div>
<?php endif; ?>

<form method="post" action="<?= e($formAction) ?>" class="form-card">
    <?= csrf_field() ?>
    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">01</span>
            <div>
                <h3>Player profile</h3>
                <p>Official PLAYER attributes. Bowling style is optional; the other fields are required.</p>
            </div>
        </div>
        <div class="form-grid">
            <div class="field<?= isset($errors['player_name']) ? ' has-error' : '' ?>">
                <label for="player_name">Player name <span class="req">*</span></label>
                <input type="text" id="player_name" name="player_name" maxlength="100" required
                       value="<?= e($values['player_name']) ?>" placeholder="e.g. Arif Hossain"
                       <?= isset($errors['player_name']) ? 'aria-invalid="true" aria-describedby="err_player_name"' : '' ?>>
                <?php if (isset($errors['player_name'])): ?><p class="field-error" id="err_player_name"><?= e($errors['player_name']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['date_of_birth']) ? ' has-error' : '' ?>">
                <label for="date_of_birth">Date of birth <span class="req">*</span></label>
                <input type="date" id="date_of_birth" name="date_of_birth" required
                       value="<?= e($values['date_of_birth']) ?>" max="<?= e(date('Y-m-d')) ?>"
                       <?= isset($errors['date_of_birth']) ? 'aria-invalid="true" aria-describedby="err_date_of_birth"' : '' ?>>
                <?php if (isset($errors['date_of_birth'])): ?><p class="field-error" id="err_date_of_birth"><?= e($errors['date_of_birth']) ?></p><?php else: ?><p class="field-hint">Age is calculated automatically from this date.</p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['playing_role']) ? ' has-error' : '' ?>">
                <label for="playing_role">Playing role <span class="req">*</span></label>
                <select id="playing_role" name="playing_role" required
                        <?= isset($errors['playing_role']) ? 'aria-invalid="true" aria-describedby="err_playing_role"' : '' ?>>
                    <option value="">Select a role…</option>
                    <?php foreach (playing_roles() as $role): ?>
                        <option value="<?= e($role) ?>"<?= selected($role, $values['playing_role']) ?>><?= e($role) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['playing_role'])): ?><p class="field-error" id="err_playing_role"><?= e($errors['playing_role']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['batting_style']) ? ' has-error' : '' ?>">
                <label for="batting_style">Batting style <span class="req">*</span></label>
                <select id="batting_style" name="batting_style" required
                        <?= isset($errors['batting_style']) ? 'aria-invalid="true" aria-describedby="err_batting_style"' : '' ?>>
                    <option value="">Select a batting style…</option>
                    <?php foreach (batting_styles() as $style): ?>
                        <option value="<?= e($style) ?>"<?= selected($style, $values['batting_style']) ?>><?= e($style) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['batting_style'])): ?><p class="field-error" id="err_batting_style"><?= e($errors['batting_style']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['bowling_style']) ? ' has-error' : '' ?>">
                <label for="bowling_style">Bowling style <span class="optional">optional</span></label>
                <select id="bowling_style" name="bowling_style"
                        <?= isset($errors['bowling_style']) ? 'aria-invalid="true" aria-describedby="err_bowling_style"' : '' ?>>
                    <option value="">Does not bowl / not recorded</option>
                    <?php foreach (bowling_styles() as $style): ?>
                        <option value="<?= e($style) ?>"<?= selected($style, $values['bowling_style']) ?>><?= e($style) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['bowling_style'])): ?><p class="field-error" id="err_bowling_style"><?= e($errors['bowling_style']) ?></p><?php else: ?><p class="field-hint">Leave empty for batters, wicket-keepers or unknown styles.</p><?php endif; ?>
            </div>
        </div>
    </section>

    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= e($cancelUrl) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= icon('check', 18) ?> <?= e($submitLabel) ?></button>
    </div>
</form>
