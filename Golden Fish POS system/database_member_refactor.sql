-- Golden Fish POS System
-- Phase 2: Safe Member Registration database migration
--
-- Run this file only after:
-- 1. Importing the database backup golden_fish_pos_db_pre_member_refactor.sql.
-- 2. Confirming the migration plan with the project owner.
-- This script does not create or delete database or table names.

USE golden_fish_pos_db;

START TRANSACTION;

-- Normalize existing local Malaysian phone numbers.
-- Example: 012-3456789 -> 60123456789
-- Example: +60123456789 -> 60123456789
UPDATE members
SET phone_number =
    CASE
        WHEN REGEXP_REPLACE(
                 REPLACE(REPLACE(REPLACE(phone_number, '+', ''), ' ', ''), '-', ''),
                 '[^0-9]',
                 ''
             ) LIKE '60%' THEN
            REGEXP_REPLACE(
                REPLACE(REPLACE(REPLACE(phone_number, '+', ''), ' ', ''), '-', ''),
                '[^0-9]',
                ''
            )
        WHEN REGEXP_REPLACE(
                 REPLACE(REPLACE(REPLACE(phone_number, '+', ''), ' ', ''), '-', ''),
                 '[^0-9]',
                 ''
             ) LIKE '01%' THEN
            CONCAT(
                '60',
                SUBSTRING(
                    REGEXP_REPLACE(
                        REPLACE(REPLACE(REPLACE(phone_number, '+', ''), ' ', ''), '-', ''),
                        '[^0-9]',
                        ''
                    ),
                    2
                )
            )
        ELSE
            REGEXP_REPLACE(
                REPLACE(REPLACE(REPLACE(phone_number, '+', ''), ' ', ''), '-', ''),
                '[^0-9]',
                ''
            )
    END;

-- Keep historical columns for data preservation, but make old optional fields nullable.
-- These values will not be collected or displayed by the new member workflow.
ALTER TABLE members
    MODIFY COLUMN phone_number VARCHAR(20) NOT NULL,
    MODIFY COLUMN full_name VARCHAR(100) NULL,
    MODIFY COLUMN email VARCHAR(254) NULL;

-- Stop before unique-key changes if normalization created duplicate phone numbers.
-- Re-run this SELECT to inspect all duplicate normalized values.
-- SELECT phone_number, COUNT(*) AS duplicate_count
-- FROM members
-- GROUP BY phone_number
-- HAVING COUNT(*) > 1;

-- Remove the old full-name-plus-phone uniqueness rule.
ALTER TABLE members
    DROP INDEX uq_members_name_phone;

-- Add the employee who registered the member.
-- NULL is allowed for existing records, because old records do not contain employee attribution.
ALTER TABLE members
    ADD COLUMN registered_by INT UNSIGNED NULL AFTER registered_at,
    ADD INDEX idx_members_registered_by (registered_by);

ALTER TABLE members
    ADD CONSTRAINT fk_members_registered_by
    FOREIGN KEY (registered_by)
    REFERENCES users(id)
    ON UPDATE CASCADE
    ON DELETE RESTRICT;

-- Replace lookup uniqueness with normalized-phone uniqueness.
ALTER TABLE members
    ADD CONSTRAINT uq_members_phone_number
    UNIQUE (phone_number);

COMMIT;
