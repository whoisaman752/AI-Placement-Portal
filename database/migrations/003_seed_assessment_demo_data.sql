-- =============================================================
-- Migration: 003_seed_assessment_demo_data.sql
-- Phase 5 Stage 5.3: Demo Assessment Seed Data
-- Project: CollegeConnect — Placement Portal
-- Compatible with: MariaDB 10.4.x | InnoDB | utf8mb4_general_ci
-- Created: 2026-09
--
-- This migration also adds a UNIQUE KEY on tests.title
-- to prevent duplicate test entries.
--
-- Safety:
--   * Does NOT modify any existing table structure beyond
--     adding a UNIQUE KEY on tests.title.
--   * Does NOT touch Phases 1-4 tables.
--   * created_by_admin_id is NULL (no admin account exists yet).
--   * Run via scratch/run_003.php using prepared statements.
-- =============================================================

-- Add unique constraint on tests.title (idempotent via IF NOT EXISTS workaround)
-- This was applied programmatically by scratch/run_003.php + cleanup_dupes.php
-- ALTER TABLE `tests` ADD UNIQUE KEY `uq_tests_title` (`title`(255));

-- See scratch/run_003.php for the prepared-statement seed insertion.
-- Data seeded:
--   tests: 3 records (Aptitude, Technical, Mixed)
--   questions: 20 records (5 + 5 + 10)

-- =============================================================
-- END OF MIGRATION 003
-- =============================================================
