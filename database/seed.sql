-- =====================================================================
-- Cricket Tournament Management System — demonstration seed data
--
-- Demonstration accounts (change these passwords before deployment):
--   ADMIN      admin@cricket.local      / Admin@123
--   ORGANIZER  organizer@cricket.local  / Organizer@123
--
-- Both passwords are stored as bcrypt hashes produced by PHP's
-- password_hash() (PASSWORD_DEFAULT). See scripts/create_admin.php for
-- safely creating or resetting an administrator account.
-- =====================================================================

SET NAMES utf8mb4;
USE cricket_management;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE bowling_card;
TRUNCATE TABLE batting_card;
TRUNCATE TABLE innings;
TRUNCATE TABLE match_lineup;
TRUNCATE TABLE match_result;
TRUNCATE TABLE knockout_source;
TRUNCATE TABLE match_side;
TRUNCATE TABLE cricket_match;
TRUNCATE TABLE venue;
TRUNCATE TABLE tournament_stage;
TRUNCATE TABLE group_membership;
TRUNCATE TABLE tournament_group;
TRUNCATE TABLE squad_member;
TRUNCATE TABLE player;
TRUNCATE TABLE team_entry;
TRUNCATE TABLE team;
TRUNCATE TABLE tournament;
TRUNCATE TABLE app_user;
SET FOREIGN_KEY_CHECKS = 1;

START TRANSACTION;

-- ---------------------------------------------------------------------
-- APP_USER (added authentication table)
-- ---------------------------------------------------------------------
INSERT INTO app_user (user_id, name, email, password_hash, role) VALUES
(1, 'Nadia Rahman', 'admin@cricket.local',
 '$2y$10$ENCbNdS0AeHti834fHzP7.H63smIqQJCjxz9IRmTamioFPzGmRgRK', 'ADMIN'),
(2, 'Imran Chowdhury', 'organizer@cricket.local',
 '$2y$10$bWionFp0bwRC6jev9FJaquhrcR77rkd8jKj6LenCZe/jmTI/b0OQy', 'ORGANIZER');

-- ---------------------------------------------------------------------
-- TOURNAMENT (created_by implements USER 1 ── creates ── N TOURNAMENT)
-- ---------------------------------------------------------------------
INSERT INTO tournament
(tournament_id, tournament_name, match_format, tournament_type, start_date, end_date,
 default_ball_limit, win_points, loss_points, tie_points, no_result_points, created_by) VALUES
(1, 'Winter T20 Cup 2026', 'T20', 'Inter-Department',
 '2026-01-10', '2026-01-25', 120, 2, 0, 1, 1, 1),
(2, 'CSE Premier League 2026', 'ODI', 'Departmental League',
 '2026-02-05', '2026-03-01', 300, 2, 0, 1, 1, 2),
(3, 'Freshers'' Knockout Sixes 2026', 'T10', 'Knockout Invitational',
 '2026-03-10', '2026-03-12', 60, 2, 0, 1, 1, 1);

-- ---------------------------------------------------------------------
-- TEAM
-- ---------------------------------------------------------------------
INSERT INTO team (team_id, team_name, department) VALUES
(1, 'Northern Warriors', 'Computer Science & Engineering'),
(2, 'Southern Strikers', 'Electrical & Electronic Engineering'),
(3, 'Eastern Eagles', 'Business Administration'),
(4, 'Western Wolves', 'Civil Engineering');

-- ---------------------------------------------------------------------
-- TEAM_ENTRY  (a team registered into a tournament)
-- ---------------------------------------------------------------------
INSERT INTO team_entry (entry_id, tournament_id, team_id, manager_name, registered_at) VALUES
(1, 1, 1, 'Rafiq Ahmed', '2026-01-02 10:15:00'),
(2, 1, 2, 'Sadia Islam', '2026-01-02 11:30:00'),
(3, 1, 3, 'Tanvir Hasan', '2026-01-03 09:05:00'),
(4, 1, 4, 'Nusrat Jahan', '2026-01-03 15:45:00'),
(5, 2, 1, 'Rafiq Ahmed', '2026-01-28 12:00:00'),
(6, 2, 2, 'Sadia Islam', '2026-01-28 13:20:00'),
(7, 2, 3, 'Tanvir Hasan', '2026-01-29 10:00:00'),
(8, 3, 2, 'Sadia Islam', '2026-03-01 09:30:00'),
(9, 3, 4, 'Nusrat Jahan', '2026-03-01 11:00:00');

-- ---------------------------------------------------------------------
-- PLAYER
-- ---------------------------------------------------------------------
INSERT INTO player (player_id, player_name, date_of_birth, playing_role, batting_style, bowling_style) VALUES
(1,  'Arif Hossain',      '1998-03-12', 'Batter',        'Right-handed', NULL),
(2,  'Mehdi Hasan',       '1997-07-21', 'Bowler',        'Right-handed', 'Right-arm fast'),
(3,  'Sabbir Rahman',     '1999-01-05', 'All-rounder',   'Left-handed',  'Left-arm orthodox'),
(4,  'Taskin Ahmed',      '2000-11-30', 'Bowler',        'Right-handed', 'Right-arm fast'),
(5,  'Nurul Hasan',       '1998-09-18', 'Wicket-keeper', 'Right-handed', NULL),
(6,  'Imrul Kayes',       '1996-05-14', 'Batter',        'Left-handed',  NULL),
(7,  'Mosaddek Hossain',  '1999-12-02', 'All-rounder',   'Right-handed', 'Right-arm off-spin'),
(8,  'Mustafizur Rahman', '1998-04-10', 'Bowler',        'Left-handed',  'Left-arm fast'),
(9,  'Towhid Hridoy',     '2001-02-04', 'Batter',        'Right-handed', NULL),
(10, 'Rishad Hossain',    '2002-06-15', 'Bowler',        'Right-handed', 'Right-arm leg-spin'),
(11, 'Jaker Ali',         '1999-08-22', 'Wicket-keeper', 'Right-handed', NULL),
(12, 'Mahedi Hasan',      '1997-10-25', 'All-rounder',   'Right-handed', 'Right-arm off-spin');

-- ---------------------------------------------------------------------
-- SQUAD_MEMBER  (one captain per entry; a player may appear in
-- multiple entries — e.g. player 1 is in entries 1, 5 and 9)
-- ---------------------------------------------------------------------
INSERT INTO squad_member (entry_id, player_id, jersey_number, is_captain) VALUES
(1, 1, 7, 1),  (1, 3, 18, 0), (1, 4, 10, 0), (1, 5, 21, 0),
(2, 2, 11, 1), (2, 6, 5, 0),  (2, 7, 14, 0), (2, 8, 9, 0),
(3, 9, 3, 1),  (3, 10, 17, 0),(3, 11, 22, 0),(3, 12, 8, 0),
(4, 2, 11, 1), (4, 3, 18, 0), (4, 4, 10, 0), (4, 8, 9, 0),
(5, 1, 7, 1),  (5, 9, 3, 0),  (5, 10, 17, 0),(5, 12, 8, 0),
(6, 4, 10, 1), (6, 5, 21, 0), (6, 6, 5, 0),  (6, 7, 14, 0),
(7, 8, 9, 1),  (7, 11, 22, 0),(7, 2, 11, 0), (7, 3, 18, 0),
(8, 2, 11, 1), (8, 7, 14, 0), (8, 8, 9, 0),  (8, 12, 8, 0),
(9, 1, 7, 0),  (9, 4, 10, 1), (9, 5, 21, 0), (9, 10, 17, 0);

-- ---------------------------------------------------------------------
-- TOURNAMENT_GROUP
-- ---------------------------------------------------------------------
INSERT INTO tournament_group (group_id, tournament_id, group_name, qualifying_places) VALUES
(1, 1, 'Group A', 2),
(2, 1, 'Group B', 2),
(3, 2, 'League', 2);

-- ---------------------------------------------------------------------
-- GROUP_MEMBERSHIP
-- ---------------------------------------------------------------------
INSERT INTO group_membership (entry_id, group_id) VALUES
(1, 1), (2, 1),
(3, 2), (4, 2),
(5, 3), (6, 3), (7, 3);

-- ---------------------------------------------------------------------
-- TOURNAMENT_STAGE
-- ---------------------------------------------------------------------
INSERT INTO tournament_stage (stage_id, tournament_id, stage_name, stage_type, stage_order) VALUES
(1, 1, 'Group Stage',   'GROUP',    1),
(2, 1, 'Semi-finals',   'KNOCKOUT', 2),
(3, 1, 'Final',         'KNOCKOUT', 3),
(4, 2, 'League Stage',  'GROUP',    1),
(5, 2, 'Final',         'KNOCKOUT', 2),
(6, 3, 'Final',         'KNOCKOUT', 1);

-- ---------------------------------------------------------------------
-- VENUE
-- ---------------------------------------------------------------------
INSERT INTO venue (venue_id, venue_name, address, city) VALUES
(1, 'Sher-e-Bangla National Cricket Stadium', 'Mirpur, Dhaka 1216', 'Dhaka'),
(2, 'Sylhet International Cricket Stadium', 'Shahid Ziaur Rahman Avenue, Sylhet', 'Sylhet'),
(3, 'Zahur Ahmed Chowdhury Stadium', 'Sagorika Road, Chattogram', 'Chattogram'),
(4, 'University Sports Ground', 'Campus Road, Uttara', 'Dhaka');

-- ---------------------------------------------------------------------
-- CRICKET_MATCH
-- ---------------------------------------------------------------------
INSERT INTO cricket_match
(match_id, stage_id, group_id, venue_id, match_number, scheduled_at, match_status) VALUES
(1,  1, 1,    1, 1, '2026-01-10 14:00:00', 'COMPLETED'),
(2,  1, 2,    2, 2, '2026-01-11 14:00:00', 'COMPLETED'),
(3,  1, 1,    1, 3, '2026-01-12 14:00:00', 'COMPLETED'),
(4,  1, 2,    2, 4, '2026-01-13 14:00:00', 'COMPLETED'),
(5,  2, NULL, 1, 1, '2026-01-17 14:00:00', 'SCHEDULED'),
(6,  2, NULL, 2, 2, '2026-01-18 14:00:00', 'SCHEDULED'),
(7,  3, NULL, 1, 1, '2026-01-21 15:00:00', 'SCHEDULED'),
(8,  4, 3,    3, 1, '2026-02-07 10:00:00', 'COMPLETED'),
(9,  4, 3,    3, 2, '2026-02-08 10:00:00', 'SCHEDULED'),
(10, 4, 3,    4, 3, '2026-02-10 10:00:00', 'SCHEDULED'),
(11, 5, NULL, 4, 1, '2026-02-15 15:00:00', 'SCHEDULED'),
(12, 6, NULL, 4, 1, '2026-03-12 16:00:00', 'SCHEDULED');

-- ---------------------------------------------------------------------
-- MATCH_SIDE  (entry_id NULL = side still to be decided)
-- ---------------------------------------------------------------------
INSERT INTO match_side (match_id, side_no, entry_id) VALUES
(1, 1, 1),  (1, 2, 2),
(2, 1, 3),  (2, 2, 4),
(3, 1, 2),  (3, 2, 1),
(4, 1, 4),  (4, 2, 3),
(5, 1, 1),  (5, 2, 4),
(6, 1, 3),  (6, 2, 2),
(7, 1, NULL), (7, 2, NULL),
(8, 1, 5),  (8, 2, 6),
(9, 1, 6),  (9, 2, 7),
(10, 1, 7), (10, 2, 5),
(11, 1, NULL), (11, 2, NULL),
(12, 1, 8), (12, 2, 9);

-- ---------------------------------------------------------------------
-- KNOCKOUT_SOURCE  (either a group/rank source or a previous match)
-- ---------------------------------------------------------------------
INSERT INTO knockout_source (match_id, side_no, source_group_id, source_match_id, qualifying_rank) VALUES
(5, 1, 1, NULL, 1),
(5, 2, 2, NULL, 2),
(6, 1, 2, NULL, 1),
(6, 2, 1, NULL, 2),
(7, 1, NULL, 5, NULL),
(7, 2, NULL, 6, NULL),
(11, 1, 3, NULL, 1),
(11, 2, 3, NULL, 2);

-- ---------------------------------------------------------------------
-- MATCH_RESULT  (winner_side_no must be a side of the same match)
-- ---------------------------------------------------------------------
INSERT INTO match_result
(match_id, winner_side_no, result_type, decision_method, decision_notes, finalized_at) VALUES
(1, 1, 'WIN', 'BY_RUNS',    'Northern Warriors won by 18 runs',  '2026-01-10 17:20:00'),
(2, 2, 'WIN', 'BY_WICKETS', 'Western Wolves won by 1 wicket',     '2026-01-11 17:05:00'),
(3, 2, 'WIN', 'BY_RUNS',    'Northern Warriors won by 12 runs',  '2026-01-12 17:10:00'),
(4, 1, 'WIN', 'BY_RUNS',    'Western Wolves won by 9 runs',      '2026-01-13 17:15:00'),
(8, 1, 'WIN', 'BY_WICKETS', 'Northern Warriors won by 1 wicket', '2026-02-07 13:30:00');

-- ---------------------------------------------------------------------
-- MATCH_LINEUP  (players listed for completed matches)
-- ---------------------------------------------------------------------
INSERT INTO match_lineup (match_id, player_id, entry_id) VALUES
(1, 1, 1), (1, 3, 1), (1, 4, 1), (1, 5, 1),
(1, 2, 2), (1, 6, 2), (1, 7, 2), (1, 8, 2),
(2, 9, 3), (2, 10, 3), (2, 11, 3), (2, 12, 3),
(2, 2, 4), (2, 3, 4), (2, 4, 4), (2, 8, 4),
(8, 1, 5), (8, 9, 5), (8, 10, 5), (8, 12, 5),
(8, 4, 6), (8, 5, 6), (8, 6, 6), (8, 7, 6);

-- ---------------------------------------------------------------------
-- INNINGS — full scorecard for match 1 (Northern Warriors vs Southern Strikers)
-- ---------------------------------------------------------------------
INSERT INTO innings
(match_id, innings_no, batting_side_no, ball_limit, wide_runs, no_ball_runs, bye_runs,
 leg_bye_runs, penalty_runs, all_out, innings_status) VALUES
(1, 1, 1, 120, 4, 1, 2, 3, 0, 1, 'COMPLETED'),
(1, 2, 2, 120, 3, 0, 1, 2, 0, 1, 'COMPLETED');

-- ---------------------------------------------------------------------
-- BATTING_CARD — match 1
--   Innings 1 (entry 1): 126 bat + 10 extras = 136 all out (16 overs, 96 balls)
--   Innings 2 (entry 2): 112 bat +  6 extras = 118 all out (15.4 overs, 94 balls)
-- ---------------------------------------------------------------------
INSERT INTO batting_card
(match_id, innings_no, player_id, batting_position, runs, balls_faced, fours, sixes, dismissal_type) VALUES
(1, 1, 1, 1, 58, 42, 6, 2, 'caught'),
(1, 1, 3, 2, 34, 28, 3, 1, 'bowled'),
(1, 1, 4, 3, 12, 10, 1, 0, 'lbw'),
(1, 1, 5, 4, 22, 16, 2, 0, 'stumped'),
(1, 2, 2, 1, 28, 24, 3, 1, 'caught'),
(1, 2, 6, 2, 40, 35, 4, 1, 'bowled'),
(1, 2, 7, 3, 30, 22, 2, 2, 'caught'),
(1, 2, 8, 4, 14, 13, 1, 0, 'bowled');

-- ---------------------------------------------------------------------
-- BOWLING_CARD — match 1
--   Innings 1 bowlers (entry 2): 96 balls, 131 runs (126 + 4 w + 1 nb), 4 wickets
--   Innings 2 bowlers (entry 1): 94 balls, 115 runs (112 + 3 w), 4 wickets
-- ---------------------------------------------------------------------
INSERT INTO bowling_card (match_id, innings_no, player_id, legal_balls, runs_conceded, wickets) VALUES
(1, 1, 2, 24, 34, 1),
(1, 1, 6, 24, 32, 1),
(1, 1, 7, 24, 30, 1),
(1, 1, 8, 24, 35, 1),
(1, 2, 4, 30, 40, 2),
(1, 2, 3, 36, 48, 1),
(1, 2, 1, 28, 27, 1);

COMMIT;
