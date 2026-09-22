-- =============================================================
-- Migration: 002_create_assessment_tables.sql
-- Phase 5: AI-Assisted Proctored Placement Assessment System
-- Project: CollegeConnect — Placement Portal
-- Engine: InnoDB | Charset: utf8mb4_general_ci (matches project)
-- Compatible with: MariaDB 10.4.x (XAMPP local stack)
-- Created: 2026-09
--
-- Safety: This file only CREATES new tables.
--         It does NOT modify, drop, or alter any existing table.
--         ON DELETE behaviour is carefully chosen to preserve
--         historical student test records.
-- =============================================================

-- -------------------------------------------------------------
-- TABLE 1: test_categories
--
-- Stores top-level groupings for tests.
-- Examples: Aptitude, Technical, Mixed
-- No FK dependency — base table, created first.
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `test_categories` (
    `id`          INT(11)      NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(100) NOT NULL,
    `description` TEXT         DEFAULT NULL,
    `created_at`  TIMESTAMP    NOT NULL DEFAULT current_timestamp(),

    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_category_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- -------------------------------------------------------------
-- TABLE 2: tests
--
-- Stores individual test/mock exam definitions.
-- Each test belongs to one category and was created by an admin.
--
-- ON DELETE for category_id -> SET NULL
--   Preserves the test record if a category is later removed.
--
-- ON DELETE for created_by_admin_id -> SET NULL
--   Preserves the test even if the admin account is deleted.
--   Historical tests must not disappear with a user account.
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `tests` (
    `id`                  INT(11)        NOT NULL AUTO_INCREMENT,
    `category_id`         INT(11)        DEFAULT NULL,
    `title`               VARCHAR(255)   NOT NULL,
    `description`         TEXT           DEFAULT NULL,
    `duration_minutes`    INT(11)        NOT NULL DEFAULT 30,
    `total_questions`     INT(11)        NOT NULL DEFAULT 0,
    `pass_mark`           DECIMAL(5,2)   NOT NULL DEFAULT 50.00,
    `is_active`           TINYINT(1)     NOT NULL DEFAULT 1,
    `created_by_admin_id` INT(11)        DEFAULT NULL,
    `created_at`          TIMESTAMP      NOT NULL DEFAULT current_timestamp(),

    PRIMARY KEY (`id`),
    KEY `idx_tests_category`  (`category_id`),
    KEY `idx_tests_admin`     (`created_by_admin_id`),
    KEY `idx_tests_is_active` (`is_active`),

    CONSTRAINT `fk_tests_category`
        FOREIGN KEY (`category_id`)
        REFERENCES `test_categories` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT `fk_tests_admin`
        FOREIGN KEY (`created_by_admin_id`)
        REFERENCES `users` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- -------------------------------------------------------------
-- TABLE 3: questions
--
-- Stores MCQ questions linked to a test.
-- Each question has four options (a-d) and one correct answer.
--
-- ON DELETE for test_id -> RESTRICT
--   A test cannot be deleted while questions still reference it.
--   Admin must remove questions first (prevents accidental data loss).
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `questions` (
    `id`             INT(11)                      NOT NULL AUTO_INCREMENT,
    `test_id`        INT(11)                      NOT NULL,
    `question_text`  TEXT                         NOT NULL,
    `option_a`       TEXT                         NOT NULL,
    `option_b`       TEXT                         NOT NULL,
    `option_c`       TEXT                         NOT NULL,
    `option_d`       TEXT                         NOT NULL,
    `correct_option` ENUM('a','b','c','d')        NOT NULL,
    `explanation`    TEXT                         DEFAULT NULL,
    `difficulty`     ENUM('easy','medium','hard') NOT NULL DEFAULT 'medium',
    `created_at`     TIMESTAMP                    NOT NULL DEFAULT current_timestamp(),

    PRIMARY KEY (`id`),
    KEY `idx_questions_test`       (`test_id`),
    KEY `idx_questions_difficulty` (`difficulty`),

    CONSTRAINT `fk_questions_test`
        FOREIGN KEY (`test_id`)
        REFERENCES `tests` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- -------------------------------------------------------------
-- TABLE 4: test_sessions
--
-- Records each individual student test attempt.
-- This is the central table linking users <-> tests <-> answers.
--
-- ON DELETE for user_id -> RESTRICT
--   A student account cannot be deleted while session records exist.
--   Historical exam records must be preserved for compliance.
--
-- ON DELETE for test_id -> RESTRICT
--   A test definition cannot be removed while sessions reference it.
--   Sessions are the audit trail and must outlive the test definition.
--
-- ip_address stored for proctoring audit purposes.
-- VARCHAR(45) supports both IPv4 and IPv6.
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `test_sessions` (
    `id`                 INT(11)                                    NOT NULL AUTO_INCREMENT,
    `user_id`            INT(11)                                    NOT NULL,
    `test_id`            INT(11)                                    NOT NULL,
    `started_at`         TIMESTAMP                                  NOT NULL DEFAULT current_timestamp(),
    `submitted_at`       TIMESTAMP                                  NULL DEFAULT NULL,
    `status`             ENUM('in_progress','completed','expired')  NOT NULL DEFAULT 'in_progress',
    `score`              DECIMAL(5,2)                               DEFAULT NULL,
    `total_questions`    INT(11)                                    NOT NULL DEFAULT 0,
    `correct_count`      INT(11)                                    NOT NULL DEFAULT 0,
    `time_taken_seconds` INT(11)                                    DEFAULT NULL,
    `ip_address`         VARCHAR(45)                                DEFAULT NULL,

    PRIMARY KEY (`id`),
    KEY `idx_sessions_user`       (`user_id`),
    KEY `idx_sessions_test`       (`test_id`),
    KEY `idx_sessions_status`     (`status`),
    KEY `idx_sessions_started_at` (`started_at`),

    CONSTRAINT `fk_sessions_user`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_sessions_test`
        FOREIGN KEY (`test_id`)
        REFERENCES `tests` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- -------------------------------------------------------------
-- TABLE 5: test_answers
--
-- Stores each individual answer submitted in a session.
-- selected_option is nullable: NULL means the student skipped
-- that question (did not answer before submitting/expiring).
--
-- ON DELETE for session_id -> CASCADE
--   If a test_session record is deleted (admin cleanup only),
--   its answer rows are meaningless without context -- safe to cascade.
--
-- ON DELETE for question_id -> RESTRICT
--   A question cannot be deleted while answer records reference it.
--   Preserves result integrity for completed tests.
--
-- UNIQUE KEY on (session_id, question_id) enforces exactly one
-- answer row per question per session.
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `test_answers` (
    `id`              INT(11)               NOT NULL AUTO_INCREMENT,
    `session_id`      INT(11)               NOT NULL,
    `question_id`     INT(11)               NOT NULL,
    `selected_option` ENUM('a','b','c','d') DEFAULT NULL,
    `is_correct`      TINYINT(1)            DEFAULT NULL,
    `answered_at`     TIMESTAMP             NULL DEFAULT NULL,

    PRIMARY KEY (`id`),
    KEY `idx_answers_session`  (`session_id`),
    KEY `idx_answers_question` (`question_id`),
    UNIQUE KEY `uq_answer_per_session_question` (`session_id`, `question_id`),

    CONSTRAINT `fk_answers_session`
        FOREIGN KEY (`session_id`)
        REFERENCES `test_sessions` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_answers_question`
        FOREIGN KEY (`question_id`)
        REFERENCES `questions` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- -------------------------------------------------------------
-- TABLE 6: proctoring_events
--
-- Records AI-proctoring violation events during a test session.
-- Created now for Stage 5.6 (webcam/proctoring implementation).
-- Will be populated by js/proctoring.js via navigator.sendBeacon().
--
-- event_type examples:
--   tab_switch       -- student switched browser tab
--   fullscreen_exit  -- student exited fullscreen
--   face_missing     -- no face detected by face-api.js
--   multiple_faces   -- more than one face detected
--   window_blur      -- browser window lost focus
--
-- ON DELETE for session_id -> CASCADE
--   Proctoring log rows are only meaningful in context of a session.
--   If a session is purged (admin cleanup), its logs go with it.
--
-- ON DELETE for user_id -> RESTRICT
--   Proctoring records are sensitive audit data. A user account
--   cannot be deleted while proctoring evidence exists against it.
-- -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `proctoring_events` (
    `id`              INT(11)      NOT NULL AUTO_INCREMENT,
    `session_id`      INT(11)      NOT NULL,
    `user_id`         INT(11)      NOT NULL,
    `event_type`      VARCHAR(50)  NOT NULL,
    `event_detail`    TEXT         DEFAULT NULL,
    `screenshot_path` VARCHAR(255) DEFAULT NULL,
    `occurred_at`     TIMESTAMP    NOT NULL DEFAULT current_timestamp(),

    PRIMARY KEY (`id`),
    KEY `idx_proctoring_session`    (`session_id`),
    KEY `idx_proctoring_user`       (`user_id`),
    KEY `idx_proctoring_event_type` (`event_type`),
    KEY `idx_proctoring_occurred`   (`occurred_at`),

    CONSTRAINT `fk_proctoring_session`
        FOREIGN KEY (`session_id`)
        REFERENCES `test_sessions` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_proctoring_user`
        FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;


-- =============================================================
-- SEED DATA: test_categories
--
-- Only the three base categories are seeded here.
-- Test and question seed data will be added in a later stage.
-- INSERT IGNORE prevents failure if this migration is re-run.
-- =============================================================
INSERT IGNORE INTO `test_categories` (`name`, `description`) VALUES
    ('Aptitude',
     'Quantitative aptitude, logical reasoning, and verbal ability tests for placement preparation.'),
    ('Technical',
     'Domain-specific technical assessments covering programming, data structures, algorithms, and CS fundamentals.'),
    ('Mixed',
     'Combined aptitude and technical tests simulating real campus placement assessment rounds.');

-- =============================================================
-- END OF MIGRATION 002
-- =============================================================
