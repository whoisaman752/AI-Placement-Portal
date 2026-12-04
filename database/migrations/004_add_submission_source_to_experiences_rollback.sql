-- Rollback Migration: 004_add_submission_source_to_experiences_rollback.sql
-- Description: Drop submission_source column from experiences table.
--
-- WARNING / DATA LOSS NOTICE:
-- This rollback drops the `submission_source` column from the `experiences` table.
-- DO NOT RUN this rollback after community experiences (where user_id = NULL) have been imported,
-- unless you have already deleted those records or explicitly planned for the loss of source metadata.
-- Without `submission_source`, imported records cannot be distinguished from native portal submissions,
-- and frontend views will lose the ability to identify community submissions.

ALTER TABLE `experiences`
DROP COLUMN IF EXISTS `submission_source`;
