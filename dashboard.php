<?php
/**
 * Dashboard — all statistics and lists are read live from MySQL.
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_login();

$pdo = db();
$user = current_user();

// Aggregate statistics (single round-trip, explicit SQL).
$statsStmt = $pdo->prepare(
    'SELECT
        (SELECT COUNT(*) FROM tournament)   AS tournaments,
        (SELECT COUNT(*) FROM team)         AS teams,
        (SELECT COUNT(*) FROM player)       AS players,
        (SELECT COUNT(*) FROM team_entry)   AS registrations,
        (SELECT COUNT(*) FROM squad_member) AS squad_members,
        (SELECT COUNT(*) FROM cricket_match) AS matches,
        (SELECT COUNT(*) FROM venue)        AS venues,
        (SELECT COUNT(*) FROM tournament_stage) AS stages'
);
$statsStmt->execute();
$stats = $statsStmt->fetch();

// Most recent tournaments.
$recentTournamentsStmt = $pdo->prepare(
    'SELECT t.tournament_id, t.tournament_name, t.match_format, t.tournament_type,
            t.start_date, t.end_date, t.default_ball_limit, t.win_points,
            (SELECT COUNT(*) FROM team_entry te WHERE te.tournament_id = t.tournament_id) AS registered_teams,
            (SELECT COUNT(*) FROM tournament_stage ts WHERE ts.tournament_id = t.tournament_id) AS stage_count
     FROM tournament t
     ORDER BY t.start_date DESC, t.tournament_id DESC
     LIMIT 5'
);
$recentTournamentsStmt->execute();
$recentTournaments = $recentTournamentsStmt->fetchAll();

// Latest team registrations.
$recentEntriesStmt = $pdo->prepare(
    'SELECT te.entry_id, te.manager_name, te.registered_at,
            tm.team_name, tm.department,
            t.tournament_id, t.tournament_name
     FROM team_entry te
     INNER JOIN team tm ON tm.team_id = te.team_id
     INNER JOIN tournament t ON t.tournament_id = te.tournament_id
     ORDER BY te.registered_at DESC, te.entry_id DESC
     LIMIT 5'
);
$recentEntriesStmt->execute();
$recentEntries = $recentEntriesStmt->fetchAll();

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$firstName = explode(' ', trim((string)$user['name']))[0] ?? (string)$user['name'];

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<section class="hero-banner">
    <div class="hero-copy">
        <span class="hero-kicker"><?= e(date('l, F j, Y')) ?></span>
        <h2><?= e($greeting) ?>, <?= e($firstName) ?>.</h2>
        <p>Your tournament desk is ready. Review the latest activity, then jump straight into fixtures, registrations and squads.</p>
        <div class="hero-actions">
            <a class="btn btn-light" href="<?= e(url('tournaments/create.php')) ?>">
                <?= icon('plus', 18) ?> New tournament
            </a>
            <a class="btn btn-ghost-light" href="<?= e(url('teams/register.php')) ?>">
                <?= icon('clipboard', 18) ?> Register a team
            </a>
        </div>
    </div>
    <div class="hero-snapshot" aria-label="Database snapshot">
        <div class="snapshot-item">
            <span class="snapshot-value"><?= (int)$stats['squad_members'] ?></span>
            <span class="snapshot-label">Squad members</span>
        </div>
        <div class="snapshot-item">
            <span class="snapshot-value"><?= (int)$stats['matches'] ?></span>
            <span class="snapshot-label">Fixtures</span>
        </div>
        <div class="snapshot-item">
            <span class="snapshot-value"><?= (int)$stats['venues'] ?></span>
            <span class="snapshot-label">Venues</span>
        </div>
        <div class="snapshot-item">
            <span class="snapshot-value"><?= (int)$stats['stages'] ?></span>
            <span class="snapshot-label">Stages</span>
        </div>
    </div>
</section>

<section class="stat-grid" aria-label="Key statistics">
    <article class="stat-card stat-green">
        <div class="stat-icon"><?= icon('trophy', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Tournaments</span>
            <span class="stat-value"><?= (int)$stats['tournaments'] ?></span>
            <span class="stat-note">Competitions in the database</span>
        </div>
        <a class="stat-link" href="<?= e(url('tournaments/index.php')) ?>" aria-label="View tournaments"><?= icon('chevron-right', 18) ?></a>
    </article>

    <article class="stat-card stat-blue">
        <div class="stat-icon"><?= icon('users', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Teams</span>
            <span class="stat-value"><?= (int)$stats['teams'] ?></span>
            <span class="stat-note">Registered cricket teams</span>
        </div>
        <a class="stat-link" href="<?= e(url('teams/index.php')) ?>" aria-label="View teams"><?= icon('chevron-right', 18) ?></a>
    </article>

    <article class="stat-card stat-amber">
        <div class="stat-icon"><?= icon('player', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Players</span>
            <span class="stat-value"><?= (int)$stats['players'] ?></span>
            <span class="stat-note">Players available for squads</span>
        </div>
        <a class="stat-link" href="<?= e(url('players/index.php')) ?>" aria-label="View players"><?= icon('chevron-right', 18) ?></a>
    </article>

    <article class="stat-card stat-violet">
        <div class="stat-icon"><?= icon('clipboard', 22) ?></div>
        <div class="stat-body">
            <span class="stat-label">Team Registrations</span>
            <span class="stat-value"><?= (int)$stats['registrations'] ?></span>
            <span class="stat-note">Tournament entries on record</span>
        </div>
        <a class="stat-link" href="<?= e(url('teams/registrations.php')) ?>" aria-label="View team registrations"><?= icon('chevron-right', 18) ?></a>
    </article>
</section>

<section class="dashboard-grid">
    <article class="card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Recent tournaments</h3>
                <p class="card-subtitle">Latest competitions ordered by start date</p>
            </div>
            <a class="text-link" href="<?= e(url('tournaments/index.php')) ?>">View all <?= icon('chevron-right', 15) ?></a>
        </div>

        <?php if (!$recentTournaments): ?>
            <div class="empty-state compact">
                <span class="empty-icon"><?= icon('trophy', 26) ?></span>
                <p>No tournaments yet. Create the first competition to get started.</p>
                <a class="btn btn-primary btn-sm" href="<?= e(url('tournaments/create.php')) ?>"><?= icon('plus', 16) ?> Create tournament</a>
            </div>
        <?php else: ?>
            <div class="list-stack">
                <?php foreach ($recentTournaments as $t): ?>
                    <a class="list-row row-link" href="<?= e(url('tournaments/view.php?id=' . (int)$t['tournament_id'])) ?>">
                        <span class="format-chip"><?= e($t['match_format']) ?></span>
                        <span class="list-row-main">
                            <strong><?= e($t['tournament_name']) ?></strong>
                            <small><?= e($t['tournament_type']) ?> &middot; <?= e(format_date($t['start_date'])) ?> – <?= e(format_date($t['end_date'])) ?></small>
                        </span>
                        <span class="list-row-meta">
                            <span class="pill pill-soft"><?= (int)$t['registered_teams'] ?> <?= (int)$t['registered_teams'] === 1 ? 'team' : 'teams' ?></span>
                            <?= icon('chevron-right', 16) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>

    <article class="card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Recently registered teams</h3>
                <p class="card-subtitle">Latest entries into tournaments</p>
            </div>
            <a class="text-link" href="<?= e(url('teams/registrations.php')) ?>">View all <?= icon('chevron-right', 15) ?></a>
        </div>

        <?php if (!$recentEntries): ?>
            <div class="empty-state compact">
                <span class="empty-icon"><?= icon('clipboard', 26) ?></span>
                <p>No team registrations yet. Register an existing team into a tournament.</p>
                <a class="btn btn-primary btn-sm" href="<?= e(url('teams/register.php')) ?>"><?= icon('plus', 16) ?> Register team</a>
            </div>
        <?php else: ?>
            <div class="list-stack">
                <?php foreach ($recentEntries as $entry): ?>
                    <a class="list-row row-link" href="<?= e(url('players/squad.php?entry_id=' . (int)$entry['entry_id'])) ?>">
                        <span class="avatar avatar-sm avatar-green" aria-hidden="true"><?= e(initials((string)$entry['team_name'])) ?></span>
                        <span class="list-row-main">
                            <strong><?= e($entry['team_name']) ?></strong>
                            <small><?= e($entry['tournament_name']) ?> &middot; Manager: <?= e($entry['manager_name']) ?></small>
                        </span>
                        <span class="list-row-meta">
                            <span class="list-row-date"><?= e(format_date($entry['registered_at'])) ?></span>
                            <?= icon('chevron-right', 16) ?>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </article>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
