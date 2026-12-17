<?php
/**
 * Feature 3B — Squad Management.
 * Assigns PLAYER rows to a TEAM_ENTRY via SQUAD_MEMBER:
 *   PK (entry_id, player_id), UK (entry_id, jersey_number)
 * A player may appear in several team entries; only one captain per squad.
 * Captain changes run inside a transaction that locks the team_entry row,
 * demotes any existing captain and promotes the new one atomically.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$pdo = db();

// All team entries for the selector.
$entriesStmt = $pdo->prepare(
    'SELECT te.entry_id, te.manager_name, te.registered_at,
            t.tournament_id, t.tournament_name, t.match_format, t.start_date, t.end_date,
            tm.team_id, tm.team_name, tm.department
     FROM team_entry te
     INNER JOIN tournament t ON t.tournament_id = te.tournament_id
     INNER JOIN team tm ON tm.team_id = te.team_id
     ORDER BY t.start_date DESC, t.tournament_id DESC, tm.team_name ASC'
);
$entriesStmt->execute();
$entries = $entriesStmt->fetchAll();

$entriesById = [];
foreach ($entries as $row) {
    $entriesById[(int)$row['entry_id']] = $row;
}

$selectedEntryId = null;
$requestedEntry = filter_input(INPUT_GET, 'entry_id', FILTER_VALIDATE_INT);
if ($requestedEntry && $requestedEntry > 0) {
    if (isset($entriesById[$requestedEntry])) {
        $selectedEntryId = $requestedEntry;
    } else {
        flash('error', 'The selected team registration could not be found.');
        redirect('players/squad.php');
    }
}

$errors = [];
$addValues = ['entry_id' => '', 'player_id' => '', 'jersey_number' => '', 'is_captain' => '0'];

if (is_post()) {
    $action = (string)($_POST['action'] ?? '');
    $postedEntryId = v_int($_POST['entry_id'] ?? '', 1, 4294967295);
    if ($postedEntryId !== null && isset($entriesById[$postedEntryId])) {
        $selectedEntryId = $postedEntryId;
    }

    $backUrl = $selectedEntryId !== null ? 'players/squad.php?entry_id=' . $selectedEntryId : 'players/squad.php';

    if (!csrf_verify()) {
        if ($action === 'add') {
            $errors['_form'] = 'Your session security token was invalid or expired. Please submit the form again.';
            $addValues = [
                'entry_id'      => $selectedEntryId !== null ? (string)$selectedEntryId : '',
                'player_id'     => trim((string)($_POST['player_id'] ?? '')),
                'jersey_number' => trim((string)($_POST['jersey_number'] ?? '')),
                'is_captain'    => isset($_POST['is_captain']) ? '1' : '0',
            ];
            if ($selectedEntryId === null) {
                flash('error', 'Please select a valid team registration.');
                redirect('players/squad.php');
            }
        } else {
            flash('error', 'Your session security token was invalid. Please try again.');
            redirect($backUrl);
        }
    } elseif ($selectedEntryId === null) {
        flash('error', 'Please select a valid team registration before managing its squad.');
        redirect('players/squad.php');
    } elseif ($action === 'add') {
        // ---------------------------------------------------------------
        // ADD PLAYER TO SQUAD
        // ---------------------------------------------------------------
        $addValues = [
            'entry_id'      => (string)$selectedEntryId,
            'player_id'     => trim((string)($_POST['player_id'] ?? '')),
            'jersey_number' => trim((string)($_POST['jersey_number'] ?? '')),
            'is_captain'    => isset($_POST['is_captain']) ? '1' : '0',
        ];
        [$validated, $clean, $errors] = validate_squad_member($_POST);
        $addValues = [
            'entry_id'      => (string)$selectedEntryId,
            'player_id'     => $validated['player_id'],
            'jersey_number' => $validated['jersey_number'],
            'is_captain'    => $validated['is_captain'],
        ];

        if (!$errors && $clean !== null) {
            $clean['entry_id'] = $selectedEntryId;

            try {
                $pdo->beginTransaction();

                // Serialize every squad mutation for this entry.
                $lock = $pdo->prepare('SELECT entry_id FROM team_entry WHERE entry_id = ? FOR UPDATE');
                $lock->execute([$selectedEntryId]);

                if (!$lock->fetch()) {
                    $pdo->rollBack();
                    $errors['entry_id'] = 'The selected team registration no longer exists.';
                } else {
                    $playerStmt = $pdo->prepare('SELECT player_id, player_name FROM player WHERE player_id = ? LIMIT 1');
                    $playerStmt->execute([$clean['player_id']]);
                    $playerRow = $playerStmt->fetch();

                    if (!$playerRow) {
                        $pdo->rollBack();
                        $errors['player_id'] = 'The selected player no longer exists.';
                    } else {
                        // PK (entry_id, player_id): a player appears once in a squad.
                        $dupStmt = $pdo->prepare('SELECT player_id FROM squad_member WHERE entry_id = ? AND player_id = ? LIMIT 1');
                        $dupStmt->execute([$selectedEntryId, $clean['player_id']]);

                        // UK (entry_id, jersey_number): jersey number is unique inside the squad.
                        $jerseyStmt = $pdo->prepare('SELECT player_id FROM squad_member WHERE entry_id = ? AND jersey_number = ? LIMIT 1');
                        $jerseyStmt->execute([$selectedEntryId, $clean['jersey_number']]);

                        if ($dupStmt->fetch()) {
                            $pdo->rollBack();
                            $errors['player_id'] = 'This player is already part of the selected squad.';
                        } elseif ($jerseyStmt->fetch()) {
                            $pdo->rollBack();
                            $errors['jersey_number'] = 'Jersey number ' . $clean['jersey_number'] . ' is already used in this squad.';
                        } else {
                            $hadCaptain = false;

                            if ($clean['is_captain'] === 1) {
                                $capStmt = $pdo->prepare('SELECT player_id FROM squad_member WHERE entry_id = ? AND is_captain = 1 LIMIT 1');
                                $capStmt->execute([$selectedEntryId]);
                                $hadCaptain = (bool)$capStmt->fetch();

                                // Demote the previous captain first so the squad never has two.
                                $demote = $pdo->prepare('UPDATE squad_member SET is_captain = 0 WHERE entry_id = ? AND is_captain = 1');
                                $demote->execute([$selectedEntryId]);
                            }

                            $insert = $pdo->prepare(
                                'INSERT INTO squad_member (entry_id, player_id, jersey_number, is_captain)
                                 VALUES (?, ?, ?, ?)'
                            );
                            $insert->execute([
                                $selectedEntryId,
                                $clean['player_id'],
                                $clean['jersey_number'],
                                $clean['is_captain'],
                            ]);

                            $pdo->commit();

                            $message = $playerRow['player_name'] . ' was added to the squad';
                            if ($clean['is_captain'] === 1) {
                                $message .= ' as captain.';
                                if ($hadCaptain) {
                                    $message .= ' The previous captain was released in the same transaction.';
                                }
                            } else {
                                $message .= '.';
                            }
                            flash('success', $message);
                            redirect('players/squad.php?entry_id=' . $selectedEntryId);
                        }
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[CricketMS] Add squad member failed: ' . $e->getMessage());

                if ($e instanceof PDOException && ($e->errorInfo[1] ?? null) === 1062) {
                    $dbMessage = $e->getMessage();
                    if (str_contains($dbMessage, 'uq_squad_member_jersey')) {
                        $errors['jersey_number'] = 'That jersey number is already used in this squad.';
                    } elseif (str_contains($dbMessage, 'PRIMARY')) {
                        $errors['player_id'] = 'This player is already part of the selected squad.';
                    } else {
                        $errors['_form'] = 'The player could not be added because of a duplicate record.';
                    }
                } else {
                    $errors['_form'] = 'The player could not be added because of a database error. Please try again.';
                }
            }
        }
    } elseif ($action === 'set_captain') {
        // ---------------------------------------------------------------
        // CHANGE CAPTAIN (safe transaction)
        // ---------------------------------------------------------------
        $playerId = v_int($_POST['player_id'] ?? '', 1, 4294967295);
        if ($playerId === null) {
            flash('error', 'Invalid player selected.');
            redirect($backUrl);
        }

        try {
            $pdo->beginTransaction();

            // Lock the team_entry row so concurrent captain changes for the
            // same squad run one after another.
            $lock = $pdo->prepare('SELECT entry_id FROM team_entry WHERE entry_id = ? FOR UPDATE');
            $lock->execute([$selectedEntryId]);
            if (!$lock->fetch()) {
                throw new RuntimeException('The selected team registration no longer exists.');
            }

            $memberStmt = $pdo->prepare(
                'SELECT sm.is_captain, p.player_name
                 FROM squad_member sm
                 INNER JOIN player p ON p.player_id = sm.player_id
                 WHERE sm.entry_id = ? AND sm.player_id = ?
                 FOR UPDATE'
            );
            $memberStmt->execute([$selectedEntryId, $playerId]);
            $member = $memberStmt->fetch();

            if (!$member) {
                $pdo->rollBack();
                flash('error', 'That player is not part of this squad.');
                redirect($backUrl);
            }

            // 1) release the current captain, 2) promote the selected player.
            $demote = $pdo->prepare('UPDATE squad_member SET is_captain = 0 WHERE entry_id = ? AND is_captain = 1');
            $demote->execute([$selectedEntryId]);

            $promote = $pdo->prepare('UPDATE squad_member SET is_captain = 1 WHERE entry_id = ? AND player_id = ?');
            $promote->execute([$selectedEntryId, $playerId]);

            $pdo->commit();
            flash('success', $member['player_name'] . ' is now the squad captain. Any previous captain was released in the same transaction.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[CricketMS] Set captain failed: ' . $e->getMessage());
            flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'The captain could not be changed because of a database error.');
        }

        redirect($backUrl);
    } elseif ($action === 'remove') {
        // ---------------------------------------------------------------
        // REMOVE PLAYER FROM SQUAD
        // ---------------------------------------------------------------
        $playerId = v_int($_POST['player_id'] ?? '', 1, 4294967295);
        if ($playerId === null) {
            flash('error', 'Invalid player selected.');
            redirect($backUrl);
        }

        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare('SELECT entry_id FROM team_entry WHERE entry_id = ? FOR UPDATE');
            $lock->execute([$selectedEntryId]);
            if (!$lock->fetch()) {
                throw new RuntimeException('The selected team registration no longer exists.');
            }

            $memberStmt = $pdo->prepare(
                'SELECT sm.is_captain, p.player_name
                 FROM squad_member sm
                 INNER JOIN player p ON p.player_id = sm.player_id
                 WHERE sm.entry_id = ? AND sm.player_id = ?
                 FOR UPDATE'
            );
            $memberStmt->execute([$selectedEntryId, $playerId]);
            $member = $memberStmt->fetch();

            if (!$member) {
                $pdo->rollBack();
                flash('error', 'That player is not part of this squad.');
                redirect($backUrl);
            }

            $delete = $pdo->prepare('DELETE FROM squad_member WHERE entry_id = ? AND player_id = ?');
            $delete->execute([$selectedEntryId, $playerId]);
            $pdo->commit();

            $message = $member['player_name'] . ' was removed from the squad.';
            if ((int)$member['is_captain'] === 1) {
                $message .= ' The squad now has no captain — assign a new one.';
            }
            flash('success', $message);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[CricketMS] Remove squad member failed: ' . $e->getMessage());
            flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'The player could not be removed because of a database error.');
        }

        redirect($backUrl);
    } else {
        flash('error', 'Unknown squad action.');
        redirect($backUrl);
    }
}

// Default to the first team entry when none was selected.
if ($selectedEntryId === null && count($entries) > 0) {
    $selectedEntryId = (int)$entries[0]['entry_id'];
}

$pageTitle = 'Squad Management';
$activeNav = 'squad';
require __DIR__ . '/../includes/header.php';

if (!$entries): ?>
    <div class="page-head">
        <div>
            <span class="page-kicker">Feature 3B &middot; Squad Management</span>
            <h2>Team squads</h2>
            <p class="page-sub">A squad belongs to a tournament team registration (TEAM_ENTRY).</p>
        </div>
    </div>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('squad', 30) ?></span>
            <h3>No team registrations yet</h3>
            <p>Register a team into a tournament first. A TEAM_ENTRY is required before players can be added to a squad.</p>
            <div class="empty-actions">
                <a class="btn btn-primary" href="<?= e(url('teams/register.php')) ?>"><?= icon('user-plus', 17) ?> Register a team</a>
                <a class="btn btn-secondary" href="<?= e(url('teams/registrations.php')) ?>">View registrations</a>
            </div>
        </div>
    </div>
<?php
    require __DIR__ . '/../includes/footer.php';
    exit;
endif;

$entry = $entriesById[$selectedEntryId];

// Complete squad for the selected team entry.
$squadStmt = $pdo->prepare(
    'SELECT sm.player_id, sm.jersey_number, sm.is_captain,
            p.player_name, p.date_of_birth, p.playing_role, p.batting_style, p.bowling_style
     FROM squad_member sm
     INNER JOIN player p ON p.player_id = sm.player_id
     WHERE sm.entry_id = ?
     ORDER BY sm.is_captain DESC, sm.jersey_number ASC, p.player_name ASC'
);
$squadStmt->execute([$selectedEntryId]);
$squadMembers = $squadStmt->fetchAll();

// Registered players who are not yet in this squad. Players already used in
// other team entries still appear here — only the (entry_id, player_id) pair
// must be unique.
$availableStmt = $pdo->prepare(
    'SELECT p.player_id, p.player_name, p.playing_role, p.batting_style
     FROM player p
     WHERE NOT EXISTS (
         SELECT 1 FROM squad_member sm
         WHERE sm.entry_id = ? AND sm.player_id = p.player_id
     )
     ORDER BY p.player_name ASC, p.player_id ASC'
);
$availableStmt->execute([$selectedEntryId]);
$availablePlayers = $availableStmt->fetchAll();

$captain = null;
$usedJerseys = [];
foreach ($squadMembers as $member) {
    $usedJerseys[] = (int)$member['jersey_number'];
    if ((int)$member['is_captain'] === 1) {
        $captain = $member;
    }
}
sort($usedJerseys);
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 3B &middot; Squad Management</span>
        <h2>Team squads</h2>
        <p class="page-sub">Assign players to a tournament team entry, set jersey numbers and manage the squad captain.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('players/index.php')) ?>"><?= icon('player', 17) ?> Player directory</a>
        <a class="btn btn-primary" href="<?= e(url('players/create.php')) ?>"><?= icon('plus', 18) ?> New player</a>
    </div>
</div>

<div class="toolbar">
    <form method="get" action="<?= e(url('players/squad.php')) ?>" class="filter-form filter-form-wide">
        <label for="entry_picker">Team entry</label>
        <select id="entry_picker" name="entry_id">
            <?php foreach ($entries as $row): ?>
                <option value="<?= (int)$row['entry_id'] ?>"<?= selected((string)$row['entry_id'], (string)$selectedEntryId) ?>>
                    <?= e($row['tournament_name']) ?> — <?= e($row['team_name']) ?> (Entry #<?= (int)$row['entry_id'] ?>)
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-secondary">Open squad</button>
    </form>
</div>

<article class="entry-summary">
    <div class="entry-summary-main">
        <span class="entry-eyebrow">Team entry #<?= (int)$entry['entry_id'] ?></span>
        <h3>
            <a class="table-link" href="<?= e(url('tournaments/view.php?id=' . (int)$entry['tournament_id'])) ?>"><?= e($entry['tournament_name']) ?></a>
        </h3>
        <p class="entry-team">
            <span class="avatar avatar-sm avatar-green" aria-hidden="true"><?= e(initials((string)$entry['team_name'])) ?></span>
            <strong><?= e($entry['team_name']) ?></strong>
            <?php if (!empty($entry['department'])): ?><span class="muted">&middot; <?= e($entry['department']) ?></span><?php endif; ?>
        </p>
    </div>
    <div class="entry-meta-grid">
        <div>
            <span class="meta-label">Format</span>
            <span class="meta-value"><span class="format-badge"><?= e($entry['match_format']) ?></span></span>
        </div>
        <div>
            <span class="meta-label">Manager</span>
            <span class="meta-value"><?= e($entry['manager_name']) ?></span>
        </div>
        <div>
            <span class="meta-label">Registered</span>
            <span class="meta-value"><?= e(format_datetime($entry['registered_at'])) ?></span>
        </div>
        <div>
            <span class="meta-label">Squad size</span>
            <span class="meta-value"><?= count($squadMembers) ?> <?= count($squadMembers) === 1 ? 'player' : 'players' ?></span>
        </div>
        <div>
            <span class="meta-label">Captain</span>
            <span class="meta-value">
                <?php if ($captain): ?>
                    <span class="captain-badge"><?= icon('star', 14) ?> <?= e($captain['player_name']) ?></span>
                <?php else: ?>
                    <span class="muted">Not assigned</span>
                <?php endif; ?>
            </span>
        </div>
    </div>
</article>

<div class="squad-grid">
    <article class="card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Squad list</h3>
                <p class="card-subtitle">SQUAD_MEMBER rows joined with PLAYER &middot; ordered by captain, then jersey number</p>
            </div>
            <span class="pill pill-soft"><?= count($squadMembers) ?> <?= count($squadMembers) === 1 ? 'player' : 'players' ?></span>
        </div>

        <?php if (!$squadMembers): ?>
            <div class="empty-state compact">
                <span class="empty-icon"><?= icon('squad', 26) ?></span>
                <h3>This squad is empty</h3>
                <p>Use the “Add player to squad” form to assign your first player, jersey number and captain.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table squad-table">
                    <thead>
                        <tr>
                            <th scope="col">Jersey</th>
                            <th scope="col">Player</th>
                            <th scope="col">Role</th>
                            <th scope="col">Captain</th>
                            <th scope="col" class="align-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($squadMembers as $member):
                            $isCaptain = (int)$member['is_captain'] === 1;
                            $age = age_from_dob($member['date_of_birth']);
                            $memberName = (string)$member['player_name'];
                        ?>
                            <tr>
                                <td><span class="jersey-badge" title="Jersey number"><?= (int)$member['jersey_number'] ?></span></td>
                                <td>
                                    <div class="entity-cell">
                                        <span class="avatar avatar-sm avatar-amber" aria-hidden="true"><?= e(initials($memberName)) ?></span>
                                        <div class="cell-title">
                                            <span class="strong"><?= e($memberName) ?></span>
                                            <span class="cell-sub">
                                                Player #<?= (int)$member['player_id'] ?>
                                                <?php if ($age !== null): ?> &middot; <?= $age ?> yrs<?php endif; ?>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="pill pill-soft"><?= e($member['playing_role']) ?></span>
                                    <span class="cell-sub block"><?= e($member['batting_style']) ?><?= $member['bowling_style'] ? ' &middot; ' . e($member['bowling_style']) : '' ?></span>
                                </td>
                                <td>
                                    <?php if ($isCaptain): ?>
                                        <span class="captain-badge"><?= icon('star', 14) ?> Captain</span>
                                    <?php else: ?>
                                        <span class="muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="action-group">
                                        <?php if (!$isCaptain): ?>
                                            <form method="post" action="<?= e(url('players/squad.php?entry_id=' . $selectedEntryId)) ?>" class="inline-form"
                                                  data-confirm="Make <?= e($memberName) ?> the captain of <?= e($entry['team_name']) ?>?<?= $captain ? ' Current captain ' . e($captain['player_name']) . ' will be released.' : '' ?>">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="set_captain">
                                                <input type="hidden" name="entry_id" value="<?= $selectedEntryId ?>">
                                                <input type="hidden" name="player_id" value="<?= (int)$member['player_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-secondary" title="Make captain">
                                                    <?= icon('star', 15) ?> Make captain
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" action="<?= e(url('players/squad.php?entry_id=' . $selectedEntryId)) ?>" class="inline-form"
                                              data-confirm="Remove <?= e($memberName) ?> from the <?= e($entry['team_name']) ?> squad?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="entry_id" value="<?= $selectedEntryId ?>">
                                            <input type="hidden" name="player_id" value="<?= (int)$member['player_id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger-soft" title="Remove from squad">
                                                <?= icon('trash', 15) ?> Remove
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="table-foot">
                <span><?= count($squadMembers) ?> <?= count($squadMembers) === 1 ? 'player' : 'players' ?> in this squad</span>
                <span class="muted"><?= icon('info', 14) ?> Captain changes run in a database transaction.</span>
            </div>
        <?php endif; ?>
    </article>

    <div class="squad-side">
        <article class="card form-card compact-form">
            <div class="card-head">
                <div>
                    <h3 class="card-title">Add player to squad</h3>
                    <p class="card-subtitle">Insert into SQUAD_MEMBER</p>
                </div>
                <a class="text-link" href="<?= e(url('players/create.php')) ?>"><?= icon('plus', 15) ?> New player</a>
            </div>

            <?php if (!empty($errors['_form'])): ?>
                <div class="alert alert-error" role="alert">
                    <span class="alert-icon"><?= icon('alert', 20) ?></span>
                    <span class="alert-text"><?= e($errors['_form']) ?></span>
                </div>
            <?php endif; ?>

            <?php if (!$availablePlayers): ?>
                <div class="empty-state compact">
                    <span class="empty-icon"><?= icon('users', 26) ?></span>
                    <p>Every registered player is already in this squad. Create a new player to add more.</p>
                </div>
            <?php else: ?>
                <form method="post" action="<?= e(url('players/squad.php?entry_id=' . $selectedEntryId)) ?>" class="stack-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="add">
                    <input type="hidden" name="entry_id" value="<?= $selectedEntryId ?>">

                    <div class="field<?= isset($errors['player_id']) ? ' has-error' : '' ?>">
                        <label for="player_id">Player <span class="req">*</span></label>
                        <select id="player_id" name="player_id" required
                                <?= isset($errors['player_id']) ? 'aria-invalid="true" aria-describedby="err_player_id"' : '' ?>>
                            <option value="">Select a registered player…</option>
                            <?php foreach ($availablePlayers as $player): ?>
                                <option value="<?= (int)$player['player_id'] ?>"<?= selected((string)$player['player_id'], $addValues['player_id']) ?>>
                                    <?= e($player['player_name']) ?> — <?= e($player['playing_role']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['player_id'])): ?><p class="field-error" id="err_player_id"><?= e($errors['player_id']) ?></p><?php else: ?><p class="field-hint">Only players not already in this squad are listed.</p><?php endif; ?>
                    </div>

                    <div class="field<?= isset($errors['jersey_number']) ? ' has-error' : '' ?>">
                        <label for="jersey_number">Jersey number <span class="req">*</span></label>
                        <input type="number" id="jersey_number" name="jersey_number" min="1" max="999" step="1" required
                               value="<?= e($addValues['jersey_number']) ?>" placeholder="e.g. 7"
                               <?= isset($errors['jersey_number']) ? 'aria-invalid="true" aria-describedby="err_jersey_number"' : '' ?>>
                        <?php if (isset($errors['jersey_number'])): ?><p class="field-error" id="err_jersey_number"><?= e($errors['jersey_number']) ?></p><?php endif; ?>
                        <?php if ($usedJerseys): ?>
                            <div class="jersey-used">
                                <span class="field-hint">In use:</span>
                                <?php foreach ($usedJerseys as $jersey): ?>
                                    <span class="jersey-mini"><?= $jersey ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="field-hint">Unique inside this squad only (1–999).</p>
                        <?php endif; ?>
                    </div>

                    <label class="checkbox-row" for="is_captain">
                        <input type="checkbox" id="is_captain" name="is_captain" value="1"<?= checked($addValues['is_captain'] === '1') ?>>
                        <span class="checkbox-box" aria-hidden="true"><?= icon('check', 14) ?></span>
                        <span class="checkbox-text">
                            <strong>Make this player captain</strong>
                            <small>If the squad already has a captain, they are released in the same transaction.</small>
                        </span>
                    </label>

                    <button type="submit" class="btn btn-primary btn-block">
                        <?= icon('plus', 18) ?> Add to squad
                    </button>
                </form>
            <?php endif; ?>
        </article>

        <aside class="info-card">
            <span class="info-card-icon"><?= icon('shield', 20) ?></span>
            <h3>Squad rules enforced</h3>
            <ul class="rule-list">
                <li><strong>Primary key:</strong> <code>(entry_id, player_id)</code> — a player appears once in this squad, but may join other team entries.</li>
                <li><strong>Unique key:</strong> <code>(entry_id, jersey_number)</code> — no two players in the same squad share a jersey number.</li>
                <li><strong>Captaincy:</strong> one captain per squad. Changes lock the <code>team_entry</code> row inside a transaction, release the old captain, then promote the new one.</li>
                <li><strong>Jersey range:</strong> whole number from 1 to 999.</li>
            </ul>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
