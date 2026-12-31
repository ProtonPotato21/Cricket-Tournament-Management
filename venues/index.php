<?php
/**
 * Feature 4 — Venue Management (list, create, edit, ADMIN delete).
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$pdo = db();
$editVenue = null;

if (isset($_GET['edit'])) {
    $editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
    if ($editId && $editId > 0) {
        $stmt = $pdo->prepare('SELECT venue_id, venue_name, address, city FROM venue WHERE venue_id = ? LIMIT 1');
        $stmt->execute([$editId]);
        $editVenue = $stmt->fetch() ?: null;
    }
}

if (is_post()) {
    if (!csrf_verify()) {
        flash('error', 'Your session security token was invalid. Please try again.');
        redirect('venues/index.php');
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'create') {
            [$vals, $clean, $errs] = validate_venue($_POST);
            if ($errs) {
                flash('error', implode(' ', array_values($errs)));
            } else {
                $ins = $pdo->prepare('INSERT INTO venue (venue_name, address, city) VALUES (?, ?, ?)');
                $ins->execute([$clean['venue_name'], $clean['address'], $clean['city']]);
                flash('success', 'Venue “' . $clean['venue_name'] . '” was added.');
            }
        } elseif ($action === 'update') {
            $id = v_int($_POST['venue_id'] ?? '', 1, 4294967295);
            [$vals, $clean, $errs] = validate_venue($_POST);
            if ($id === null || $errs) {
                flash('error', $errs ? implode(' ', array_values($errs)) : 'Invalid venue selected.');
            } else {
                $upd = $pdo->prepare('UPDATE venue SET venue_name = ?, address = ?, city = ? WHERE venue_id = ?');
                $upd->execute([$clean['venue_name'], $clean['address'], $clean['city'], $id]);
                flash('success', 'Venue “' . $clean['venue_name'] . '” was updated.');
            }
        } elseif ($action === 'delete') {
            require_admin();
            $id = v_int($_POST['venue_id'] ?? '', 1, 4294967295);
            if ($id === null) {
                flash('error', 'Invalid venue selected.');
            } else {
                $chk = $pdo->prepare('SELECT COUNT(*) FROM cricket_match WHERE venue_id = ?');
                $chk->execute([$id]);
                $cnt = (int)$chk->fetchColumn();
                if ($cnt > 0) {
                    flash('error', 'Cannot delete venue: it is used by ' . $cnt . ' scheduled/completed match(es).');
                } else {
                    $del = $pdo->prepare('DELETE FROM venue WHERE venue_id = ?');
                    $del->execute([$id]);
                    flash('success', 'Venue deleted.');
                }
            }
        }
    } catch (PDOException $e) {
        error_log('[CricketMS] Venue action failed: ' . $e->getMessage());
        flash('error', 'Database error while updating venues.');
    }
    redirect('venues/index.php');
}

$venuesStmt = $pdo->prepare(
    'SELECT v.venue_id, v.venue_name, v.address, v.city,
            (SELECT COUNT(*) FROM cricket_match m WHERE m.venue_id = v.venue_id) AS match_count
     FROM venue v
     ORDER BY v.city ASC, v.venue_name ASC'
);
$venuesStmt->execute();
$venues = $venuesStmt->fetchAll();

$pageTitle = 'Venues';
$activeNav = 'venues';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 4 &middot; Match Venues</span>
        <h2>Venue directory</h2>
        <p class="page-sub"><?= count($venues) ?> <?= count($venues) === 1 ? 'ground' : 'grounds' ?> available for match scheduling.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('matches/index.php')) ?>"><?= icon('calendar', 17) ?> Fixtures</a>
    </div>
</div>

<div class="split-grid">
    <article class="card table-card">
        <?php if (!$venues): ?>
            <div class="empty-state">
                <span class="empty-icon"><?= icon('map-pin', 30) ?></span>
                <h3>No venues yet</h3>
                <p>Add a cricket ground using the form to start scheduling matches.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Venue</th>
                            <th scope="col">City</th>
                            <th scope="col">Matches</th>
                            <th scope="col" class="align-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($venues as $v): ?>
                            <tr>
                                <td>
                                    <div class="cell-title">
                                        <span class="strong"><?= e($v['venue_name']) ?></span>
                                        <span class="cell-sub"><?= e($v['address']) ?></span>
                                    </div>
                                </td>
                                <td><span class="pill pill-soft"><?= e($v['city']) ?></span></td>
                                <td><?= (int)$v['match_count'] ?></td>
                                <td>
                                    <div class="action-group">
                                        <a class="btn btn-sm btn-secondary" href="<?= e(url('venues/index.php?edit=' . (int)$v['venue_id'])) ?>"><?= icon('edit', 14) ?> Edit</a>
                                        <?php if (is_admin()): ?>
                                            <form method="post" action="<?= e(url('venues/index.php')) ?>" class="inline-form"
                                                  data-confirm="Delete venue “<?= e($v['venue_name']) ?>”?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="venue_id" value="<?= (int)$v['venue_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger-soft"><?= icon('trash', 14) ?> Delete</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>

    <form method="post" action="<?= e(url('venues/index.php')) ?>" class="form-card compact-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $editVenue ? 'update' : 'create' ?>">
        <?php if ($editVenue): ?>
            <input type="hidden" name="venue_id" value="<?= (int)$editVenue['venue_id'] ?>">
        <?php endif; ?>

        <h3 class="card-title"><?= $editVenue ? 'Edit venue' : 'Add venue' ?></h3>
        <p class="card-subtitle">Managed in the <code>venue</code> table.</p>

        <div class="field">
            <label for="venue_name">Venue name <span class="req">*</span></label>
            <input type="text" id="venue_name" name="venue_name" maxlength="120" required
                   value="<?= e($editVenue['venue_name'] ?? '') ?>" placeholder="e.g. National Cricket Ground">
        </div>
        <div class="field">
            <label for="address">Address <span class="req">*</span></label>
            <input type="text" id="address" name="address" maxlength="200" required
                   value="<?= e($editVenue['address'] ?? '') ?>" placeholder="e.g. Mirpur, Dhaka 1216">
        </div>
        <div class="field">
            <label for="city">City <span class="req">*</span></label>
            <input type="text" id="city" name="city" maxlength="80" required
                   value="<?= e($editVenue['city'] ?? '') ?>" placeholder="e.g. Dhaka">
        </div>
        <div class="form-actions-inline">
            <button type="submit" class="btn btn-primary btn-block"><?= icon($editVenue ? 'check' : 'plus', 17) ?> <?= $editVenue ? 'Save changes' : 'Add venue' ?></button>
            <?php if ($editVenue): ?>
                <a class="btn btn-secondary" href="<?= e(url('venues/index.php')) ?>">Cancel</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
