-- =====================================================================
-- Cricket Tournament Management System
-- Database schema (MySQL 5.7+ / MariaDB 10.2+)
--
-- Implements all 17 tables from the official relational schema
-- (Cricket_Relational_Schema_Updated.pdf) plus APP_USER, which is
-- required for login/authentication (Feature 0).
--
-- Documented addition:
--   * app_user(user_id, name, email, password_hash, role, created_at)
--   * tournament.created_by -> app_user(user_id) ON DELETE SET NULL
--     (implements the USER 1 ── creates ── N TOURNAMENT relationship
--      from the classic ER diagram; the relational schema omitted it)
--
-- Relationship numbers in comments (e.g. 01) refer to the numbered
-- relationship lines in the supplied relational schema diagram.
-- =====================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS cricket_management
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE cricket_management;

-- Drop in reverse dependency order so the script can be re-imported.
DROP TABLE IF EXISTS bowling_card;
DROP TABLE IF EXISTS batting_card;
DROP TABLE IF EXISTS innings;
DROP TABLE IF EXISTS match_lineup;
DROP TABLE IF EXISTS match_result;
DROP TABLE IF EXISTS knockout_source;
DROP TABLE IF EXISTS match_side;
DROP TABLE IF EXISTS cricket_match;
DROP TABLE IF EXISTS venue;
DROP TABLE IF EXISTS tournament_stage;
DROP TABLE IF EXISTS group_membership;
DROP TABLE IF EXISTS tournament_group;
DROP TABLE IF EXISTS squad_member;
DROP TABLE IF EXISTS player;
DROP TABLE IF EXISTS team_entry;
DROP TABLE IF EXISTS team;
DROP TABLE IF EXISTS tournament;
DROP TABLE IF EXISTS app_user;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 18. APP_USER  (added for Feature 0 — authentication)
-- ---------------------------------------------------------------------
CREATE TABLE app_user (
  user_id       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name          VARCHAR(100) NOT NULL,
  email         VARCHAR(150) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('ADMIN', 'ORGANIZER') NOT NULL DEFAULT 'ORGANIZER',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  UNIQUE KEY uq_app_user_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 01. TOURNAMENT
--     created_by is the documented FK to APP_USER (USER creates TOURNAMENT).
-- ---------------------------------------------------------------------
CREATE TABLE tournament (
  tournament_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tournament_name    VARCHAR(150) NOT NULL,
  match_format       VARCHAR(50) NOT NULL,
  tournament_type    VARCHAR(50) NOT NULL,
  start_date         DATE NOT NULL,
  end_date           DATE NOT NULL,
  default_ball_limit SMALLINT UNSIGNED NOT NULL,
  win_points         TINYINT UNSIGNED NOT NULL DEFAULT 2,
  loss_points        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  tie_points         TINYINT UNSIGNED NOT NULL DEFAULT 1,
  no_result_points   TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_by         INT UNSIGNED NULL,
  PRIMARY KEY (tournament_id),
  KEY idx_tournament_created_by (created_by),
  KEY idx_tournament_dates (start_date, end_date),
  CONSTRAINT chk_tournament_dates CHECK (end_date >= start_date),
  CONSTRAINT chk_tournament_ball_limit CHECK (default_ball_limit > 0),
  CONSTRAINT fk_tournament_created_by
    FOREIGN KEY (created_by) REFERENCES app_user (user_id)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 02. TEAM
-- ---------------------------------------------------------------------
CREATE TABLE team (
  team_id    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  team_name  VARCHAR(100) NOT NULL,
  department VARCHAR(100) NULL,
  PRIMARY KEY (team_id),
  KEY idx_team_name (team_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 03. TEAM_ENTRY
--     UK (tournament_id, team_id)
--     01: tournament_id -> TOURNAMENT
--     02/03: team_id   -> TEAM
-- ---------------------------------------------------------------------
CREATE TABLE team_entry (
  entry_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tournament_id INT UNSIGNED NOT NULL,
  team_id       INT UNSIGNED NOT NULL,
  manager_name  VARCHAR(100) NOT NULL,
  registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (entry_id),
  UNIQUE KEY uq_team_entry_tournament_team (tournament_id, team_id),
  KEY idx_team_entry_team (team_id),
  KEY idx_team_entry_registered_at (registered_at),
  CONSTRAINT fk_team_entry_tournament
    FOREIGN KEY (tournament_id) REFERENCES tournament (tournament_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_team_entry_team
    FOREIGN KEY (team_id) REFERENCES team (team_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 04. PLAYER
-- ---------------------------------------------------------------------
CREATE TABLE player (
  player_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  player_name   VARCHAR(100) NOT NULL,
  date_of_birth DATE NOT NULL,
  playing_role  VARCHAR(50) NOT NULL,
  batting_style VARCHAR(50) NOT NULL,
  bowling_style VARCHAR(80) NULL,
  PRIMARY KEY (player_id),
  KEY idx_player_name (player_name),
  KEY idx_player_role (playing_role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 05. SQUAD_MEMBER
--     PK (entry_id, player_id)
--     UK (entry_id, jersey_number)
--     05: entry_id  -> TEAM_ENTRY
--     06: player_id -> PLAYER
--     The composite PK allows one player to appear for multiple
--     team entries (e.g. different tournaments).
-- ---------------------------------------------------------------------
CREATE TABLE squad_member (
  entry_id      INT UNSIGNED NOT NULL,
  player_id     INT UNSIGNED NOT NULL,
  jersey_number SMALLINT UNSIGNED NOT NULL,
  is_captain    TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (entry_id, player_id),
  UNIQUE KEY uq_squad_member_jersey (entry_id, jersey_number),
  KEY idx_squad_member_player (player_id),
  CONSTRAINT chk_squad_member_jersey CHECK (jersey_number BETWEEN 1 AND 999),
  CONSTRAINT chk_squad_member_captain CHECK (is_captain IN (0, 1)),
  CONSTRAINT fk_squad_member_entry
    FOREIGN KEY (entry_id) REFERENCES team_entry (entry_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_squad_member_player
    FOREIGN KEY (player_id) REFERENCES player (player_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 06. TOURNAMENT_GROUP
--     UK (tournament_id, group_name)
--     07: tournament_id -> TOURNAMENT
-- ---------------------------------------------------------------------
CREATE TABLE tournament_group (
  group_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tournament_id     INT UNSIGNED NOT NULL,
  group_name        VARCHAR(50) NOT NULL,
  qualifying_places TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (group_id),
  UNIQUE KEY uq_tournament_group_name (tournament_id, group_name),
  CONSTRAINT chk_tournament_group_qualifying CHECK (qualifying_places >= 1),
  CONSTRAINT fk_tournament_group_tournament
    FOREIGN KEY (tournament_id) REFERENCES tournament (tournament_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 07. GROUP_MEMBERSHIP
--     PK (entry_id, group_id)
--     04: entry_id -> TEAM_ENTRY
--     08: group_id -> TOURNAMENT_GROUP
-- ---------------------------------------------------------------------
CREATE TABLE group_membership (
  entry_id INT UNSIGNED NOT NULL,
  group_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (entry_id, group_id),
  KEY idx_group_membership_group (group_id),
  CONSTRAINT fk_group_membership_entry
    FOREIGN KEY (entry_id) REFERENCES team_entry (entry_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_group_membership_group
    FOREIGN KEY (group_id) REFERENCES tournament_group (group_id)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 08. TOURNAMENT_STAGE
--     UK (tournament_id, stage_order)
--     09: tournament_id -> TOURNAMENT
-- ---------------------------------------------------------------------
CREATE TABLE tournament_stage (
  stage_id      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  tournament_id INT UNSIGNED NOT NULL,
  stage_name    VARCHAR(80) NOT NULL,
  stage_type    VARCHAR(40) NOT NULL,
  stage_order   SMALLINT UNSIGNED NOT NULL,
  PRIMARY KEY (stage_id),
  UNIQUE KEY uq_tournament_stage_order (tournament_id, stage_order),
  CONSTRAINT chk_tournament_stage_order CHECK (stage_order >= 1),
  CONSTRAINT fk_tournament_stage_tournament
    FOREIGN KEY (tournament_id) REFERENCES tournament (tournament_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 09. VENUE
-- ---------------------------------------------------------------------
CREATE TABLE venue (
  venue_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  venue_name VARCHAR(120) NOT NULL,
  address    VARCHAR(200) NOT NULL,
  city       VARCHAR(80) NOT NULL,
  PRIMARY KEY (venue_id),
  KEY idx_venue_city (city)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 10. CRICKET_MATCH
--     UK (stage_id, match_number)
--     10: stage_id -> TOURNAMENT_STAGE
--     11: group_id -> TOURNAMENT_GROUP (nullable)
--     12: venue_id -> VENUE
-- ---------------------------------------------------------------------
CREATE TABLE cricket_match (
  match_id     INT UNSIGNED NOT NULL AUTO_INCREMENT,
  stage_id     INT UNSIGNED NOT NULL,
  group_id     INT UNSIGNED NULL,
  venue_id     INT UNSIGNED NOT NULL,
  match_number INT UNSIGNED NOT NULL,
  scheduled_at DATETIME NOT NULL,
  match_status VARCHAR(30) NOT NULL DEFAULT 'SCHEDULED',
  PRIMARY KEY (match_id),
  UNIQUE KEY uq_cricket_match_stage_number (stage_id, match_number),
  KEY idx_cricket_match_group (group_id),
  KEY idx_cricket_match_venue (venue_id),
  KEY idx_cricket_match_scheduled (scheduled_at),
  CONSTRAINT chk_cricket_match_number CHECK (match_number >= 1),
  CONSTRAINT fk_cricket_match_stage
    FOREIGN KEY (stage_id) REFERENCES tournament_stage (stage_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_cricket_match_group
    FOREIGN KEY (group_id) REFERENCES tournament_group (group_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_cricket_match_venue
    FOREIGN KEY (venue_id) REFERENCES venue (venue_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 11. MATCH_SIDE
--     PK (match_id, side_no)
--     UK (match_id, entry_id)  -- entry_id NULL for "to be decided"
--     13: match_id -> CRICKET_MATCH
--     14: entry_id -> TEAM_ENTRY (nullable)
-- ---------------------------------------------------------------------
CREATE TABLE match_side (
  match_id INT UNSIGNED NOT NULL,
  side_no  TINYINT UNSIGNED NOT NULL,
  entry_id INT UNSIGNED NULL,
  PRIMARY KEY (match_id, side_no),
  UNIQUE KEY uq_match_side_entry (match_id, entry_id),
  KEY idx_match_side_entry (entry_id),
  CONSTRAINT chk_match_side_no CHECK (side_no IN (1, 2)),
  CONSTRAINT fk_match_side_match
    FOREIGN KEY (match_id) REFERENCES cricket_match (match_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_match_side_entry
    FOREIGN KEY (entry_id) REFERENCES team_entry (entry_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 12. KNOCKOUT_SOURCE
--     PK (match_id, side_no)
--     UK (source_group_id, qualifying_rank)
--     UK (source_match_id)
--     15: (match_id, side_no) -> MATCH_SIDE
--     16: source_group_id -> TOURNAMENT_GROUP (nullable)
--     17: source_match_id -> CRICKET_MATCH (nullable, earlier match)
-- ---------------------------------------------------------------------
CREATE TABLE knockout_source (
  match_id         INT UNSIGNED NOT NULL,
  side_no          TINYINT UNSIGNED NOT NULL,
  source_group_id  INT UNSIGNED NULL,
  source_match_id  INT UNSIGNED NULL,
  qualifying_rank  TINYINT UNSIGNED NULL,
  PRIMARY KEY (match_id, side_no),
  UNIQUE KEY uq_knockout_source_group_rank (source_group_id, qualifying_rank),
  UNIQUE KEY uq_knockout_source_match (source_match_id),
  KEY idx_knockout_source_group (source_group_id),
  CONSTRAINT chk_knockout_source_side CHECK (side_no IN (1, 2)),
  CONSTRAINT chk_knockout_source_rank CHECK (qualifying_rank IS NULL OR qualifying_rank >= 1),
  CONSTRAINT fk_knockout_source_side
    FOREIGN KEY (match_id, side_no) REFERENCES match_side (match_id, side_no)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_knockout_source_group
    FOREIGN KEY (source_group_id) REFERENCES tournament_group (group_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_knockout_source_match
    FOREIGN KEY (source_match_id) REFERENCES cricket_match (match_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 13. MATCH_RESULT
--     PK (match_id)
--     winner_side_no nullable (ties / no results)
--     18: match_id -> CRICKET_MATCH
--     19: (match_id, winner_side_no) -> MATCH_SIDE(match_id, side_no)
-- ---------------------------------------------------------------------
CREATE TABLE match_result (
  match_id        INT UNSIGNED NOT NULL,
  winner_side_no  TINYINT UNSIGNED NULL,
  result_type     VARCHAR(40) NOT NULL,
  decision_method VARCHAR(60) NOT NULL,
  decision_notes  VARCHAR(255) NULL,
  finalized_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (match_id),
  KEY idx_match_result_winner (match_id, winner_side_no),
  CONSTRAINT chk_match_result_winner_side CHECK (winner_side_no IS NULL OR winner_side_no IN (1, 2)),
  CONSTRAINT fk_match_result_match
    FOREIGN KEY (match_id) REFERENCES cricket_match (match_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_match_result_winner
    FOREIGN KEY (match_id, winner_side_no) REFERENCES match_side (match_id, side_no)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 14. MATCH_LINEUP
--     PK (match_id, player_id)
--     20: match_id -> CRICKET_MATCH
--     21: player_id -> PLAYER
--     22: entry_id -> TEAM_ENTRY
-- ---------------------------------------------------------------------
CREATE TABLE match_lineup (
  match_id  INT UNSIGNED NOT NULL,
  player_id INT UNSIGNED NOT NULL,
  entry_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (match_id, player_id),
  KEY idx_match_lineup_player (player_id),
  KEY idx_match_lineup_entry (entry_id),
  CONSTRAINT fk_match_lineup_match
    FOREIGN KEY (match_id) REFERENCES cricket_match (match_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_match_lineup_player
    FOREIGN KEY (player_id) REFERENCES player (player_id)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_match_lineup_entry
    FOREIGN KEY (entry_id) REFERENCES team_entry (entry_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 15. INNINGS
--     PK (match_id, innings_no)
--     UK (match_id, batting_side_no)
--     23: match_id -> CRICKET_MATCH
--     24: (match_id, batting_side_no) -> MATCH_SIDE(match_id, side_no)
-- ---------------------------------------------------------------------
CREATE TABLE innings (
  match_id        INT UNSIGNED NOT NULL,
  innings_no      TINYINT UNSIGNED NOT NULL,
  batting_side_no TINYINT UNSIGNED NOT NULL,
  ball_limit      SMALLINT UNSIGNED NOT NULL,
  wide_runs       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  no_ball_runs    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  bye_runs        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  leg_bye_runs    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  penalty_runs    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  all_out         TINYINT(1) NOT NULL DEFAULT 0,
  innings_status  VARCHAR(30) NOT NULL DEFAULT 'IN_PROGRESS',
  PRIMARY KEY (match_id, innings_no),
  UNIQUE KEY uq_innings_batting_side (match_id, batting_side_no),
  KEY idx_innings_batting_side (match_id, batting_side_no),
  CONSTRAINT chk_innings_batting_side CHECK (batting_side_no IN (1, 2)),
  CONSTRAINT chk_innings_all_out CHECK (all_out IN (0, 1)),
  CONSTRAINT chk_innings_ball_limit CHECK (ball_limit > 0),
  CONSTRAINT fk_innings_match
    FOREIGN KEY (match_id) REFERENCES cricket_match (match_id)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_innings_batting_side
    FOREIGN KEY (match_id, batting_side_no) REFERENCES match_side (match_id, side_no)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 16. BATTING_CARD
--     PK (match_id, innings_no, player_id)
--     UK (match_id, innings_no, batting_position)
--     25: (match_id, innings_no) -> INNINGS
--     player_id -> PLAYER
-- ---------------------------------------------------------------------
CREATE TABLE batting_card (
  match_id         INT UNSIGNED NOT NULL,
  innings_no       TINYINT UNSIGNED NOT NULL,
  player_id        INT UNSIGNED NOT NULL,
  batting_position TINYINT UNSIGNED NOT NULL,
  runs             SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  balls_faced      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  fours            TINYINT UNSIGNED NOT NULL DEFAULT 0,
  sixes            TINYINT UNSIGNED NOT NULL DEFAULT 0,
  dismissal_type   VARCHAR(50) NOT NULL,
  PRIMARY KEY (match_id, innings_no, player_id),
  UNIQUE KEY uq_batting_card_position (match_id, innings_no, batting_position),
  KEY idx_batting_card_player (player_id),
  CONSTRAINT chk_batting_card_position CHECK (batting_position >= 1),
  CONSTRAINT fk_batting_card_innings
    FOREIGN KEY (match_id, innings_no) REFERENCES innings (match_id, innings_no)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_batting_card_player
    FOREIGN KEY (player_id) REFERENCES player (player_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 17. BOWLING_CARD
--     PK (match_id, innings_no, player_id)
--     (match_id, innings_no) -> INNINGS
--     player_id -> PLAYER
-- ---------------------------------------------------------------------
CREATE TABLE bowling_card (
  match_id      INT UNSIGNED NOT NULL,
  innings_no    TINYINT UNSIGNED NOT NULL,
  player_id     INT UNSIGNED NOT NULL,
  legal_balls   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  runs_conceded SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  wickets       TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (match_id, innings_no, player_id),
  KEY idx_bowling_card_player (player_id),
  CONSTRAINT fk_bowling_card_innings
    FOREIGN KEY (match_id, innings_no) REFERENCES innings (match_id, innings_no)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_bowling_card_player
    FOREIGN KEY (player_id) REFERENCES player (player_id)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
