-- =============================================================
--  Phase 21 follow-up migration — the armed ladder's fingerprint
--
--  Adds `general_harvest_board.ladder_hash`: the SHA-256 of the ten
--  amounts at the arm instant (`GeneralHarvestLevel::fingerprint()`).
--
--  `GeneralHarvestService::reconcile()` compares the stored ladder to
--  that digest, so "a ladder level changed after the arm" (D-23) is
--  decided by **value**. The older check counted rows whose
--  `updated_at` had moved past `armed_at`, which a settings save that
--  rewrote the ten identical amounts could trigger without changing a
--  single peso (G-01, QA24-27).
--
--  No backfill. A board armed before this column carries no record of
--  the amounts it froze, so writing today's amounts in as "what the arm
--  saw" would bless a ladder that may have been edited. Those boards
--  keep `ladder_hash = NULL`; the reconcile keeps the older stamp rule
--  for them (and says so in a `ladder_unverified` warning) until a
--  business reset and a fresh arm record a digest.
--
--      mysql -u <user> <database> < database/migrations/028_general_harvest_ladder_hash.sql
--
--  Idempotent: the column is added only while it is absent, so a second
--  run changes nothing.
-- =============================================================

SET NAMES utf8mb4;

-- general_harvest_board.ladder_hash — 64 hex characters, NULL when the
-- board was armed before this column existed (or is unarmed).
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'general_harvest_board'
    AND COLUMN_NAME = 'ladder_hash');
SET @sql := IF(@has = 0,
  'ALTER TABLE general_harvest_board ADD COLUMN ladder_hash CHAR(64) NULL AFTER armed_by',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
