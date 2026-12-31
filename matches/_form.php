<?php
/**
 * Shared fixture form partial for matches/create.php and matches/edit.php.
 * Expects: $values, $errors, $stages, $groups, $entries, $venues, $formAction, $submitLabel, $isEdit.
 */
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}
?>
<form method="post" action="<?= e($formAction) ?>" class="form-card">
    <?= csrf_field() ?>
    <input type="hidden" name="tournament_id" value="<?= e($values['tournament_id']) ?>">

    <?php if (!empty($errors['_form'])): ?>
        <div class="alert alert-error" role="alert">
            <span class="alert-icon"><?= icon('alert', 20) ?></span>
            <span class="alert-text"><?= e($errors['_form']) ?></span>
        </div>
    <?php elseif ($errors): ?>
        <div class="alert alert-error" role="alert">
            <span class="alert-icon"><?= icon('alert', 20) ?></span>
            <span class="alert-text">Please review the highlighted fields and try again.</span>
        </div>
    <?php endif; ?>

    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">01</span>
            <div>
                <h3>Fixture classification</h3>
                <p>Select the tournament stage, optional group, match number, and status.</p>
            </div>
        </div>
        <div class="form-grid">
            <div class="field<?= isset($errors['stage_id']) ? ' has-error' : '' ?>">
                <label for="stage_id">Stage <span class="req">*</span></label>
                <select id="stage_id" name="stage_id" required>
                    <option value="">Select a stage…</option>
                    <?php foreach ($stages as $st): ?>
                        <option value="<?= (int)$st['stage_id'] ?>"<?= selected((string)$st['stage_id'], $values['stage_id']) ?>>
                            <?= e($st['stage_order'] . '. ' . $st['stage_name'] . ' (' . $st['stage_type'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['stage_id'])): ?><p class="field-error"><?= e($errors['stage_id']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['group_id']) ? ' has-error' : '' ?>">
                <label for="group_id">Group <span class="muted">(optional for knockouts)</span></label>
                <select id="group_id" name="group_id">
                    <option value="">None (knockout / ungrouped)</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?= (int)$g['group_id'] ?>"<?= selected((string)$g['group_id'], $values['group_id']) ?>>
                            <?= e($g['group_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['group_id'])): ?><p class="field-error"><?= e($errors['group_id']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['match_number']) ? ' has-error' : '' ?>">
                <label for="match_number">Match number <span class="req">*</span></label>
                <input type="number" id="match_number" name="match_number" min="1" required value="<?= e($values['match_number']) ?>">
                <?php if (isset($errors['match_number'])): ?><p class="field-error"><?= e($errors['match_number']) ?></p><?php else: ?><p class="field-hint">Unique within the selected stage.</p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['match_status']) ? ' has-error' : '' ?>">
                <label for="match_status">Match status <span class="req">*</span></label>
                <select id="match_status" name="match_status" required>
                    <?php foreach (match_statuses() as $st): ?>
                        <option value="<?= e($st) ?>"<?= selected($st, $values['match_status']) ?>><?= e(str_replace('_', ' ', $st)) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['match_status'])): ?><p class="field-error"><?= e($errors['match_status']) ?></p><?php endif; ?>
            </div>
        </div>
    </section>

    <section class="form-section">
        <div class="form-section-head">
            <span class="section-num">02</span>
            <div>
                <h3>Schedule, venue &amp; participating teams</h3>
                <p>Assign registered teams or leave a side as “To be decided” for knockout fixtures.</p>
            </div>
        </div>
        <div class="form-grid">
            <div class="field<?= isset($errors['venue_id']) ? ' has-error' : '' ?>">
                <label for="venue_id">Venue <span class="req">*</span></label>
                <select id="venue_id" name="venue_id" required>
                    <option value="">Select a venue…</option>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?= (int)$v['venue_id'] ?>"<?= selected((string)$v['venue_id'], $values['venue_id']) ?>>
                            <?= e($v['venue_name'] . ' — ' . $v['city']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['venue_id'])): ?><p class="field-error"><?= e($errors['venue_id']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['scheduled_at']) ? ' has-error' : '' ?>">
                <label for="scheduled_at">Scheduled date &amp; time <span class="req">*</span></label>
                <input type="datetime-local" id="scheduled_at" name="scheduled_at" required value="<?= e($values['scheduled_at']) ?>">
                <?php if (isset($errors['scheduled_at'])): ?><p class="field-error"><?= e($errors['scheduled_at']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['side1_entry']) ? ' has-error' : '' ?>">
                <label for="side1_entry">Side 1</label>
                <select id="side1_entry" name="side1_entry">
                    <option value="">To be decided (TBD)</option>
                    <?php foreach ($entries as $en): ?>
                        <option value="<?= (int)$en['entry_id'] ?>"<?= selected((string)$en['entry_id'], $values['side1_entry']) ?>>
                            <?= e($en['team_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['side1_entry'])): ?><p class="field-error"><?= e($errors['side1_entry']) ?></p><?php endif; ?>
            </div>

            <div class="field<?= isset($errors['side2_entry']) ? ' has-error' : '' ?>">
                <label for="side2_entry">Side 2</label>
                <select id="side2_entry" name="side2_entry">
                    <option value="">To be decided (TBD)</option>
                    <?php foreach ($entries as $en): ?>
                        <option value="<?= (int)$en['entry_id'] ?>"<?= selected((string)$en['entry_id'], $values['side2_entry']) ?>>
                            <?= e($en['team_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['side2_entry'])): ?><p class="field-error"><?= e($errors['side2_entry']) ?></p><?php endif; ?>
            </div>
        </div>
    </section>

    <div class="form-actions">
        <a class="btn btn-secondary" href="<?= e(url('matches/index.php?tournament_id=' . $values['tournament_id'])) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary"><?= icon('check', 17) ?> <?= e($submitLabel) ?></button>
    </div>
</form>
