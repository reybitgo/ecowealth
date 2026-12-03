-- =============================================================
--  Phase 26G migration — the board can never lose a member (DOC-01)
--
--  `harvest_queue.user_id` was `ON DELETE CASCADE` (024_team_harvest.sql):
--  deleting a member silently deleted their position, every threshold
--  after it moved, and `wallet_reconcile.php` failed `board_bounds`.
--  QA24 reproduced exactly that after a member cleanup.
--
--  This file re-creates `fk_hq_user` with `ON DELETE RESTRICT` under the
--  same name. MySQL then refuses the member delete (error 1451) while a
--  position exists; the supported path is **suspend**, never delete
--  (spec §7.3, plan §9).
--
--  Apply this **after** the reset and cleanup order is deployed:
--  `DatabaseResetService` clears `harvest_queue` before `users`, and
--  every QA/cleanup script deletes the queue rows first. The other order
--  breaks `bin/db_reset.php` the moment the FK exists.
--
--  Two ALTERs, not one: MySQL validates the new constraint name before
--  it applies the DROP, so a same-name DROP + ADD in one statement fails
--  with error 1826. The second statement also covers a database that
--  somehow lost the constraint.
--
--  Idempotent: guarded by information_schema, so running the file twice
--  changes nothing.
--
--      mysql -u root <db> < database/migrations/030_harvest_queue_restrict.sql
-- =============================================================

SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'harvest_queue'
    AND CONSTRAINT_NAME = 'fk_hq_user'
    AND DELETE_RULE = 'RESTRICT');

SET @present := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'harvest_queue'
    AND CONSTRAINT_NAME = 'fk_hq_user'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY');

/* 1. Drop the old rule, if there is one and it is not already RESTRICT. */
SET @sql := IF(@has = 0 AND @present > 0,
  'ALTER TABLE harvest_queue DROP FOREIGN KEY fk_hq_user',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

/* 2. Add it back with RESTRICT (or create it when it was missing). */
SET @sql := IF(@has = 0,
  'ALTER TABLE harvest_queue ADD CONSTRAINT fk_hq_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE RESTRICT',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
