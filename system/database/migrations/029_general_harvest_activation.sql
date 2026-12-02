-- =============================================================
--  Phase 26 migration — the activation trigger's source value
--
--  Applies to a Phase 25 database and changes exactly one column:
--  `harvest_queue.source` gains `'activation'`, appended **last** so
--  MySQL can take the instant/in-place ENUM path (the same technique
--  as 019's `royalty`, 020's `team_harvest` and 021's
--  `general_harvest`).
--
--  No other change. Every existing row keeps its value (`registration`,
--  `seed` or `repair`); an unknown value is still refused by MySQL.
--  A legacy `registration` row is never rewritten by Phase 26C — the
--  reset and rebuild are 26F/26E business decisions, not this file.
--
--      mysql -u root <db> < database/migrations/029_general_harvest_activation.sql
--
--  Idempotent: the change is guarded by information_schema, so running
--  the file twice changes nothing.
-- =============================================================

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'harvest_queue'
    AND COLUMN_NAME = 'source'
    AND COLUMN_TYPE LIKE '%activation%');
SET @sql := IF(@has = 0,
  "ALTER TABLE harvest_queue MODIFY COLUMN source
     ENUM('registration','seed','repair','activation')
     NOT NULL DEFAULT 'registration'",
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
