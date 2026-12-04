-- Migration: 004_add_submission_source_to_experiences.sql
-- Description: Add submission_source column to experiences table to distinguish between
--              native website submissions ('portal') and external Google Forms community imports ('google_forms').
-- Reversible: Yes (see 004_add_submission_source_to_experiences_rollback.sql)

ALTER TABLE `experiences`
ADD COLUMN IF NOT EXISTS `submission_source` VARCHAR(30) NOT NULL DEFAULT 'portal'
AFTER `package`;

-- Explicitly ensure all pre-existing records default to 'portal'
UPDATE `experiences`
SET `submission_source` = 'portal'
WHERE `submission_source` IS NULL OR `submission_source` = '';
