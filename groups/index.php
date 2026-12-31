<?php
/**
 * Feature 4 — Group & Stage Management.
 * Manages TOURNAMENT_GROUP, GROUP_MEMBERSHIP, and TOURNAMENT_STAGE rows.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validation.php';
require_login();

$pdo = db();

$tStmt = $pdo->prepare(
    'SELECT tournament_id, tournament_name, match_format, tournament_type, start_date, end_date
     FROM tournament ORDER BY start_date DESC, tournament_id DESC'
);
$tStmt->execute();
$tournaments = $tStmt->fetchAll();

$tournamentsById = [];
foreach ($tournaments as $t) {
    $tournamentsById[(int)$t['tournament_id']] = $t;
}

$selectedTournamentId = null;
$requestedTid = filter_input(INPUT_GET, 'tournament_id', FILTER_VALIDATE_INT);
if ($requestedTid && $requestedTid > 0 && isset($tournamentsById[$requestedTid])) {
    $selectedTournamentId = $requestedTid;
} elseif ($tournaments) {
    $selectedTournamentId = (int)$tournaments[0]['tournament_id'];
}

$errors = [];

if (is_post()) {
    $action = (string)($_POST['action'] ?? '');
    $postedTid = v_int($_POST['tournament_id'] ?? '', 1, 4294967295);
    if ($postedTid !== null && isset($tournamentsById[$postedTid])) {
        $selectedTournamentId = $postedTid;
    }
    $backUrl = $selectedTournamentId ? 'groups/index.php?tournament_id=' . $selectedTournamentId : 'groups/index.php';

    if (!csrf_verify()) {
        flash('error', 'Your session security token was invalid or expired. Please try again.');
        redirect($backUrl);
    }

    if ($selectedTournamentId === null) {
        flash('error', 'Please select a valid tournament first.');
        redirect('groups/index.php');
    }

    try {
        if ($action === 'create_group') {
            [$vals, $clean, $errs] = validate_group($_POST);
            if ($errs) {
                $errors = $errs;
                flash('error', implode(' ', array_values($errs)));
            } else {
                $dup = $pdo->prepare('SELECT group_id FROM tournament_group WHERE tournament_id = ? AND group_name = ? LIMIT 1');
                $dup->execute([$selectedTournamentId, $clean['group_name']]);
                if ($dup->fetch()) {
                    flash('error', 'A group named “' . $clean['group_name'] . '” already exists in this tournament.');
                } else {
                    $ins = $pdo->prepare('INSERT INTO tournament_group (tournament_id, group_name, qualifying_places) VALUES (?, ?, ?)');
                    $ins->execute([$selectedTournamentId, $clean['group_name'], $clean['qualifying_places']]);
                    flash('success', 'Group “' . $clean['group_name'] . '” was created.');
                    redirect($backUrl);
                }
            }
        } elseif ($action === 'update_group') {
            $groupId = v_int($_POST['group_id'] ?? '', 1, 4294967295);
            [$vals, $clean, $errs] = validate_group($_POST);
            if ($groupId === null || $errs) {
                flash('error', $errs ? implode(' ', array_values($errs)) : 'Invalid group selected.');
            } else {
                $dup = $pdo->prepare('SELECT group_id FROM tournament_group WHERE tournament_id = ? AND group_name = ? AND group_id <> ? LIMIT 1');
                $dup->execute([$selectedTournamentId, $clean['group_name'], $groupId]);
                if ($dup->fetch()) {
                    flash('error', 'Another group named “' . $clean['group_name'] . '” already exists.');
                } else {
                    $upd = $pdo->prepare('UPDATE tournament_group SET group_name = ?, qualifying_places = ? WHERE group_id = ? AND tournament_id = ?');
                    $upd->execute([$clean['group_name'], $clean['qualifying_places'], $groupId, $selectedTournamentId]);
                    flash('success', 'Group “' . $clean['group_name'] . '” was updated.');
                    redirect($backUrl);
                }
            }
        } elseif ($action === 'delete_group') {
            require_admin();
            $groupId = v_int($_POST['group_id'] ?? '', 1, 4294967295);
            if ($groupId === null) {
                flash('error', 'Invalid group selected.');
                redirect($backUrl);
            }
            $chk = $pdo->prepare(
                'SELECT (SELECT COUNT(*) FROM cricket_match WHERE group_id = ?) AS matches_cnt,
                        (SELECT COUNT(*) FROM knockout_source WHERE source_group_id = ?) AS ks_cnt,
                        (SELECT COUNT(*) FROM group_membership WHERE group_id = ?) AS member_cnt'
            );
            $chk->execute([$groupId, $groupId, $groupId]);
            $deps = $chk->fetch();
            if ((int)$deps['matches_cnt'] > 0 || (int)$deps['ks_cnt'] > 0) {
                flash('error', 'Cannot delete group: it is referenced by ' . (int)$deps['matches_cnt'] . ' fixture(s) and ' . (int)$deps['ks_cnt'] . ' knockout source link(s).');
            } else {
                $del = $pdo->prepare('DELETE FROM tournament_group WHERE group_id = ? AND tournament_id = ?');
                $del->execute([$groupId, $selectedTournamentId]);
                flash('success', 'Group deleted.' . ((int)$deps['member_cnt'] > 0 ? ' ' . (int)$deps['member_cnt'] . ' team assignment(s) were also removed.' : ''));
            }
            redirect($backUrl);
        } elseif ($action === 'assign_team') {
            $groupId = v_int($_POST['group_id'] ?? '', 1, 4294967295);
            $entryId = v_int($_POST['entry_id'] ?? '', 1, 4294967295);
            if ($groupId === null || $entryId === null) {
                flash('error', 'Please select both a group and a registered team.');
                redirect($backUrl);
            }
            // Verify both belong to this tournament.
            $gOk = $pdo->prepare('SELECT group_name FROM tournament_group WHERE group_id = ? AND tournament_id = ? LIMIT 1');
            $gOk->execute([$groupId, $selectedTournamentId]);
            $gName = $gOk->fetchColumn();

            $eOk = $pdo->prepare(
                'SELECT tm.team_name FROM team_entry te INNER JOIN team tm ON tm.team_id = te.team_id
                 WHERE te.entry_id = ? AND te.tournament_id = ? LIMIT 1'
            );
            $eOk->execute([$entryId, $selectedTournamentId]);
            $teamName = $eOk->fetchColumn();

            if ($gName === false || $teamName === false) {
                flash('error', 'Invalid group or team registration for this tournament.');
                redirect($backUrl);
            }

            $dup = $pdo->prepare('SELECT 1 FROM group_membership WHERE entry_id = ? AND group_id = ? LIMIT 1');
            $dup->execute([$entryId, $groupId]);

            // A team entry belongs to at most one group per tournament.
            $otherGrp = $pdo->prepare(
                'SELECT g.group_name FROM group_membership gm
                 INNER JOIN tournament_group g ON g.group_id = gm.group_id
                 WHERE gm.entry_id = ? AND g.tournament_id = ? LIMIT 1'
            );
            $otherGrp->execute([$entryId, $selectedTournamentId]);
            $existingGroup = $otherGrp->fetchColumn();

            if ($dup->fetch()) {
                flash('error', '“' . $teamName . '” is already assigned to ' . $gName . '.');
            } elseif ($existingGroup !== false) {
                flash('error', '“' . $teamName . '” already belongs to ' . $existingGroup . '. Remove it from that group first.');
            } else {
                $ins = $pdo->prepare('INSERT INTO group_membership (entry_id, group_id) VALUES (?, ?)');
                $ins->execute([$entryId, $groupId]);
                flash('success', '“' . $teamName . '” was added to ' . $gName . '.');
            }
            redirect($backUrl);
        } elseif ($action === 'remove_member') {
            $groupId = v_int($_POST['group_id'] ?? '', 1, 4294967295);
            $entryId = v_int($_POST['entry_id'] ?? '', 1, 4294967295);
            if ($groupId !== null && $entryId !== null) {
                $del = $pdo->prepare(
                    'DELETE gm FROM group_membership gm
                     INNER JOIN tournament_group g ON g.group_id = gm.group_id
                     WHERE gm.group_id = ? AND gm.entry_id = ? AND g.tournament_id = ?'
                );
                $del->execute([$groupId, $entryId, $selectedTournamentId]);
                flash('success', 'Team removed from group.');
            }
            redirect($backUrl);
        } elseif ($action === 'create_stage') {
            [$vals, $clean, $errs] = validate_stage($_POST);
            if ($errs) {
                flash('error', implode(' ', array_values($errs)));
            } else {
                $dup = $pdo->prepare('SELECT stage_id FROM tournament_stage WHERE tournament_id = ? AND stage_order = ? LIMIT 1');
                $dup->execute([$selectedTournamentId, $clean['stage_order']]);
                if ($dup->fetch()) {
                    flash('error', 'Stage order ' . $clean['stage_order'] . ' is already used in this tournament.');
                } else {
                    $ins = $pdo->prepare('INSERT INTO tournament_stage (tournament_id, stage_name, stage_type, stage_order) VALUES (?, ?, ?, ?)');
                    $ins->execute([$selectedTournamentId, $clean['stage_name'], $clean['stage_type'], $clean['stage_order']]);
                    flash('success', 'Stage “' . $clean['stage_name'] . '” was created.');
                    redirect($backUrl);
                }
            }
        } elseif ($action === 'update_stage') {
            $stageId = v_int($_POST['stage_id'] ?? '', 1, 4294967295);
            [$vals, $clean, $errs] = validate_stage($_POST);
            if ($stageId === null || $errs) {
                flash('error', $errs ? implode(' ', array_values($errs)) : 'Invalid stage selected.');
            } else {
                $dup = $pdo->prepare('SELECT stage_id FROM tournament_stage WHERE tournament_id = ? AND stage_order = ? AND stage_id <> ? LIMIT 1');
                $dup->execute([$selectedTournamentId, $clean['stage_order'], $stageId]);
                if ($dup->fetch()) {
                    flash('error', 'Stage order ' . $clean['stage_order'] . ' is already used by another stage in this tournament.');
                } else {
                    $upd = $pdo->prepare('UPDATE tournament_stage SET stage_name = ?, stage_type = ?, stage_order = ? WHERE stage_id = ? AND tournament_id = ?');
                    $upd->execute([$clean['stage_name'], $clean['stage_type'], $clean['stage_order'], $stageId, $selectedTournamentId]);
                    flash('success', 'Stage “' . $clean['stage_name'] . '” was updated.');
                    redirect($backUrl);
                }
            }
        } elseif ($action === 'delete_stage') {
            require_admin();
            $stageId = v_int($_POST['stage_id'] ?? '', 1, 4294967295);
            if ($stageId === null) {
                flash('error', 'Invalid stage selected.');
                redirect($backUrl);
            }
            $chk = $pdo->prepare('SELECT COUNT(*) FROM cricket_match WHERE stage_id = ?');
            $chk->execute([$stageId]);
            $cnt = (int)$chk->fetchColumn();
            if ($cnt > 0) {
                flash('error', 'Cannot delete stage: it still contains ' . $cnt . ' fixture(s).');
            } else {
                $del = $pdo->prepare('DELETE FROM tournament_stage WHERE stage_id = ? AND tournament_id = ?');
                $del->execute([$stageId, $selectedTournamentId]);
                flash('success', 'Stage deleted.');
            }
            redirect($backUrl);
        }
    } catch (PDOException $e) {
        error_log('[CricketMS] Group/stage action failed: ' . $e->getMessage());
        flash('error', $e->getCode() === '23000'
            ? 'Operation blocked by a database uniqueness or foreign-key constraint.'
            : 'A database error occurred while saving.');
        redirect($backUrl);
    }
}

$groups = [];
$membersByGroup = [];
$stages = [];
$entries = [];
$assignedEntryIds = [];
$nextStageOrder = 1;

if ($selectedTournamentId !== null) {
    $gStmt = $pdo->prepare(
        'SELECT g.group_id, g.group_name, g.qualifying_places,
                (SELECT COUNT(*) FROM cricket_match m WHERE m.group_id = g.group_id) AS match_count
         FROM tournament_group g
         WHERE g.tournament_id = ?
         ORDER BY g.group_name ASC'
    );
    $gStmt->execute([$selectedTournamentId]);
    $groups = $gStmt->fetchAll();

    $mStmt = $pdo->prepare(
        'SELECT gm.group_id, gm.entry_id, tm.team_name, tm.department, te.manager_name
         FROM group_membership gm
         INNER JOIN tournament_group g ON g.group_id = gm.group_id
         INNER JOIN team_entry te ON te.entry_id = gm.entry_id
         INNER JOIN team tm ON tm.team_id = te.team_id
         WHERE g.tournament_id = ?
         ORDER BY tm.team_name ASC'
    );
    $mStmt->execute([$selectedTournamentId]);
    foreach ($mStmt->fetchAll() as $row) {
        $membersByGroup[(int)$row['group_id']][] = $row;
        $assignedEntryIds[(int)$row['entry_id']] = true;
    }

    $eStmt = $pdo->prepare(
        'SELECT te.entry_id, tm.team_name, tm.department
         FROM team_entry te
         INNER JOIN team tm ON tm.team_id = te.team_id
         WHERE te.tournament_id = ?
         ORDER BY tm.team_name ASC'
    );
    $eStmt->execute([$selectedTournamentId]);
    $entries = $eStmt->fetchAll();

    $sStmt = $pdo->prepare(
        'SELECT s.stage_id, s.stage_name, s.stage_type, s.stage_order,
                (SELECT COUNT(*) FROM cricket_match m WHERE m.stage_id = s.stage_id) AS match_count
         FROM tournament_stage s
         WHERE s.tournament_id = ?
         ORDER BY s.stage_order ASC, s.stage_id ASC'
    );
    $sStmt->execute([$selectedTournamentId]);
    $stages = $sStmt->fetchAll();
    if ($stages) {
        $nextStageOrder = max(array_map(static function (array $s): int {
            return (int)$s['stage_order'];
        }, $stages)) + 1;
    }
}

$pageTitle = 'Groups & Stages';
$activeNav = 'groups';
require __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div>
        <span class="page-kicker">Feature 4 &middot; Group &amp; Fixture Management</span>
        <h2>Groups, memberships &amp; stages</h2>
        <p class="page-sub">Divide registered teams into groups and define tournament stages before scheduling fixtures.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('venues/index.php')) ?>"><?= icon('map-pin', 17) ?> Venues</a>
        <a class="btn btn-primary" href="<?= e(url('matches/create.php' . ($selectedTournamentId ? '?tournament_id=' . $selectedTournamentId : ''))) ?>">
            <?= icon('plus', 17) ?> New fixture
        </a>
    </div>
</div>

<?php if (!$tournaments): ?>
    <div class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('trophy', 30) ?></span>
            <h3>No tournaments yet</h3>
            <p>Create a tournament first to configure groups, stages, and fixtures.</p>
            <a class="btn btn-primary" href="<?= e(url('tournaments/create.php')) ?>"><?= icon('plus', 17) ?> Create tournament</a>
        </div>
    </div>
<?php else: ?>
    <div class="toolbar">
        <form method="get" action="<?= e(url('groups/index.php')) ?>" class="filter-form filter-form-wide">
            <label for="tournament_id">Tournament</label>
            <select id="tournament_id" name="tournament_id">
                <?php foreach ($tournaments as $t): ?>
                    <option value="<?= (int)$t['tournament_id'] ?>"<?= selected((string)$t['tournament_id'], (string)$selectedTournamentId) ?>>
                        <?= e($t['tournament_name']) ?> (<?= e($t['match_format']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-secondary">Switch</button>
        </form>
        <div class="toolbar-links">
            <a class="btn btn-sm btn-ghost" href="<?= e(url('matches/index.php?tournament_id=' . $selectedTournamentId)) ?>"><?= icon('calendar', 15) ?> View fixtures</a>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('standings/index.php?tournament_id=' . $selectedTournamentId)) ?>"><?= icon('bar-chart', 15) ?> Points table</a>
            <a class="btn btn-sm btn-ghost" href="<?= e(url('knockout/index.php?tournament_id=' . $selectedTournamentId)) ?>"><?= icon('git-branch', 15) ?> Knockout</a>
        </div>
    </div>

    <div class="split-grid">
        <!-- Groups Column -->
        <div class="stack-col">
            <article class="card">
                <div class="card-head">
                    <div>
                        <h3 class="card-title">Tournament groups</h3>
                        <p class="card-subtitle">Assign registered teams and configure qualifying spots per group.</p>
                    </div>
                    <span class="pill pill-soft"><?= count($groups) ?></span>
                </div>

                <?php if (!$groups): ?>
                    <div class="empty-state compact">
                        <span class="empty-icon"><?= icon('layers', 26) ?></span>
                        <p>No groups yet for this tournament. Create a group on the right (or below) to divide teams.</p>
                    </div>
                <?php else: ?>
                    <div class="group-card-list">
                        <?php foreach ($groups as $g):
                            $gid = (int)$g['group_id'];
                            $members = $membersByGroup[$gid] ?? [];
                            $memberEntryIds = array_column($members, 'entry_id');
                            $availableEntries = array_filter($entries, static function (array $en) use ($memberEntryIds, $assignedEntryIds): bool {
                                return !in_array((int)$en['entry_id'], array_map('intval', $memberEntryIds), true)
                                    && !isset($assignedEntryIds[(int)$en['entry_id']]);
                            });
                        ?>
                            <div class="group-box">
                                <div class="group-box-head">
                                    <div>
                                        <strong><?= e($g['group_name']) ?></strong>
                                        <span class="pill pill-outline"><?= (int)$g['qualifying_places'] ?> qualify</span>
                                        <span class="muted small-inline"><?= (int)$g['match_count'] ?> <?= (int)$g['match_count'] === 1 ? 'fixture' : 'fixtures' ?></span>
                                    </div>
                                    <div class="action-group">
                                        <?php if (is_admin()): ?>
                                            <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="inline-form"
                                                  data-confirm="Delete group “<?= e($g['group_name']) ?>”? Team memberships inside this group will be removed.">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_group">
                                                <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                                                <input type="hidden" name="group_id" value="<?= $gid ?>">
                                                <button type="submit" class="btn btn-sm btn-danger-soft"><?= icon('trash', 14) ?></button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="inline-edit-row">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="update_group">
                                    <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                                    <input type="hidden" name="group_id" value="<?= $gid ?>">
                                    <input type="text" name="group_name" value="<?= e($g['group_name']) ?>" maxlength="50" required aria-label="Group name">
                                    <input type="number" name="qualifying_places" value="<?= (int)$g['qualifying_places'] ?>" min="1" max="255" required aria-label="Qualifying places" class="num-sm">
                                    <button type="submit" class="btn btn-sm btn-secondary">Update</button>
                                </form>

                                <?php if (!$members): ?>
                                    <p class="muted small-note">No teams assigned yet.</p>
                                <?php else: ?>
                                    <ul class="member-chips">
                                        <?php foreach ($members as $mem): ?>
                                            <li>
                                                <span><?= e($mem['team_name']) ?></span>
                                                <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="inline-form">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="remove_member">
                                                    <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                                                    <input type="hidden" name="group_id" value="<?= $gid ?>">
                                                    <input type="hidden" name="entry_id" value="<?= (int)$mem['entry_id'] ?>">
                                                    <button type="submit" class="chip-remove" title="Remove from group" aria-label="Remove <?= e($mem['team_name']) ?> from group">&times;</button>
                                                </form>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>

                                <?php if ($availableEntries): ?>
                                    <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="inline-assign-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="assign_team">
                                        <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                                        <input type="hidden" name="group_id" value="<?= $gid ?>">
                                        <select name="entry_id" required aria-label="Select team to assign">
                                            <option value="">Assign registered team…</option>
                                            <?php foreach ($availableEntries as $en): ?>
                                                <option value="<?= (int)$en['entry_id'] ?>"><?= e($en['team_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-sm btn-primary"><?= icon('plus', 14) ?> Add</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </article>

            <!-- Stages Card -->
            <article class="card">
                <div class="card-head">
                    <div>
                        <h3 class="card-title">Tournament stages</h3>
                        <p class="card-subtitle">GROUP, LEAGUE, and KNOCKOUT stages ordered by sequence.</p>
                    </div>
                    <span class="pill pill-soft"><?= count($stages) ?></span>
                </div>

                <?php if (!$stages): ?>
                    <p class="muted small-note">No stages configured yet. Add a stage using the form.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th scope="col">#</th>
                                    <th scope="col">Stage</th>
                                    <th scope="col">Type</th>
                                    <th scope="col">Fixtures</th>
                                    <th scope="col" class="align-right">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($stages as $s): ?>
                                    <tr>
                                        <td><span class="stage-num sm"><?= (int)$s['stage_order'] ?></span></td>
                                        <td>
                                            <strong><?= e($s['stage_name']) ?></strong>
                                            <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="inline-edit-row">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="update_stage">
                                                <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                                                <input type="hidden" name="stage_id" value="<?= (int)$s['stage_id'] ?>">
                                                <input type="text" name="stage_name" value="<?= e($s['stage_name']) ?>" maxlength="80" required aria-label="Stage name">
                                                <select name="stage_type" aria-label="Stage type">
                                                    <?php foreach (stage_types() as $type): ?>
                                                        <option value="<?= e($type) ?>"<?= selected($type, (string)$s['stage_type']) ?>><?= e($type) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <input type="number" name="stage_order" value="<?= (int)$s['stage_order'] ?>" min="1" max="65535" required aria-label="Stage order" class="num-sm">
                                                <button type="submit" class="btn btn-sm btn-secondary">Update</button>
                                            </form>
                                        </td>
                                        <td><span class="pill <?= $s['stage_type'] === 'KNOCKOUT' ? 'pill-amber' : 'pill-soft' ?>"><?= e($s['stage_type']) ?></span></td>
                                        <td><?= (int)$s['match_count'] ?></td>
                                        <td class="align-right">
                                            <?php if (is_admin()): ?>
                                                <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="inline-form"
                                                      data-confirm="Delete stage “<?= e($s['stage_name']) ?>”?">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="delete_stage">
                                                    <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                                                    <input type="hidden" name="stage_id" value="<?= (int)$s['stage_id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger-soft"><?= icon('trash', 14) ?></button>
                                                </form>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </article>
        </div>

        <!-- Forms Column -->
        <div class="stack-col">
            <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="form-card compact-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_group">
                <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                <h3 class="card-title">Create group</h3>
                <p class="card-subtitle">Adds a row to <code>tournament_group</code>.</p>

                <div class="field">
                    <label for="group_name">Group name <span class="req">*</span></label>
                    <input type="text" id="group_name" name="group_name" maxlength="50" required placeholder="e.g. Group C">
                </div>
                <div class="field">
                    <label for="qualifying_places">Qualifying places <span class="req">*</span></label>
                    <input type="number" id="qualifying_places" name="qualifying_places" min="1" max="255" value="2" required>
                    <p class="field-hint">How many top teams qualify for knockout stages.</p>
                </div>
                <button type="submit" class="btn btn-primary btn-block"><?= icon('plus', 17) ?> Create group</button>
            </form>

            <form method="post" action="<?= e(url('groups/index.php?tournament_id=' . $selectedTournamentId)) ?>" class="form-card compact-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_stage">
                <input type="hidden" name="tournament_id" value="<?= (int)$selectedTournamentId ?>">
                <h3 class="card-title">Add tournament stage</h3>
                <p class="card-subtitle">Adds a row to <code>tournament_stage</code>.</p>

                <div class="field">
                    <label for="stage_name">Stage name <span class="req">*</span></label>
                    <input type="text" id="stage_name" name="stage_name" maxlength="80" required placeholder="e.g. Quarter-finals">
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="stage_type">Stage type <span class="req">*</span></label>
                        <select id="stage_type" name="stage_type" required>
                            <?php foreach (stage_types() as $type): ?>
                                <option value="<?= e($type) ?>"><?= e($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="stage_order">Order <span class="req">*</span></label>
                        <input type="number" id="stage_order" name="stage_order" min="1" max="65535" value="<?= $nextStageOrder ?>" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary btn-block"><?= icon('plus', 17) ?> Add stage</button>
            </form>

            <?php if (!$entries): ?>
                <aside class="info-card">
                    <span class="info-card-icon"><?= icon('info', 20) ?></span>
                    <h3>No teams registered yet</h3>
                    <p>Register teams in this tournament first so you can divide them into groups.</p>
                    <a class="text-link" href="<?= e(url('teams/register.php?tournament_id=' . $selectedTournamentId)) ?>">Register teams <?= icon('chevron-right', 15) ?></a>
                </aside>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
