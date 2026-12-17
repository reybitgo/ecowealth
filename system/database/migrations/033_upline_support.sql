-- =============================================================
--  Phase 30 migration — Upline Support foundation
--
--  Applies to a Phase 29 database and adds:
--
--    packages.upline_support_enabled / upline_support_levels /
--             upline_support_min_directs
--    package_upline_support_levels   the 1–10 ladder per package
--    upline_support_awards           the award ledger (empty)
--    commissions.upline_support_processed_at / upline_support_total
--    ewallet_ledger.ref_type  + 'upline_support' (appended last)
--    settings.upline_support_enabled = '0'
--    the default 10 / 5 / 2 / 0 … ladder for every existing package
--
--  No money moves: both switches stay off and no award row is
--  written. Existing commissions are stamped processed with 0.00
--  once, when the stamp columns are first added, so there is no
--  backfill.
--
--  Idempotent: every ALTER is guarded by information_schema, the
--  commission stamp runs only when its column is first added, and
--  the ladder seed inserts only for a package that has no rows.
--
--      mysql -u root <db> < database/migrations/033_upline_support.sql
-- =============================================================

SET NAMES utf8mb4;

-- 1. packages -----------------------------------------------------
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'packages' AND COLUMN_NAME = 'upline_support_enabled');
SET @sql := IF(@has = 0,
  'ALTER TABLE packages ADD COLUMN upline_support_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER indirect_enabled',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'packages' AND COLUMN_NAME = 'upline_support_levels');
SET @sql := IF(@has = 0,
  'ALTER TABLE packages ADD COLUMN upline_support_levels TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER upline_support_enabled',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'packages' AND COLUMN_NAME = 'upline_support_min_directs');
SET @sql := IF(@has = 0,
  'ALTER TABLE packages ADD COLUMN upline_support_min_directs SMALLINT UNSIGNED NOT NULL DEFAULT 3 AFTER upline_support_levels',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. package_upline_support_levels -------------------------------
CREATE TABLE IF NOT EXISTS package_upline_support_levels (
  package_id INT UNSIGNED     NOT NULL,
  level      TINYINT UNSIGNED NOT NULL,
  percent    DECIMAL(6,3)     NOT NULL DEFAULT 0.000,
  PRIMARY KEY (package_id, level),
  CONSTRAINT fk_pusl_package FOREIGN KEY (package_id) REFERENCES packages (id) ON DELETE CASCADE,
  CONSTRAINT chk_pusl_level   CHECK (level BETWEEN 1 AND 10),
  CONSTRAINT chk_pusl_percent CHECK (percent >= 0 AND percent <= 100)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 3. upline_support_awards ---------------------------------------
CREATE TABLE IF NOT EXISTS upline_support_awards (
  id                   INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  source_commission_id INT UNSIGNED     NOT NULL,
  earner_id            INT UNSIGNED     NOT NULL,
  user_id              INT UNSIGNED     NOT NULL,
  package_id           INT UNSIGNED     NOT NULL,
  level                TINYINT UNSIGNED NOT NULL,
  base_amount          DECIMAL(12,2)    NOT NULL,
  rate_pct             DECIMAL(6,3)     NOT NULL,
  pool_amount          DECIMAL(12,2)    NOT NULL,
  amount               DECIMAL(12,2)    NOT NULL DEFAULT 0.00,
  status               ENUM('credited','skipped','voided') NOT NULL DEFAULT 'credited',
  reason               VARCHAR(120)     NULL,
  ledger_id            INT UNSIGNED     NULL,
  created_at           TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_upline_support_event (source_commission_id, user_id, level),
  KEY idx_usa_source (source_commission_id),
  KEY idx_usa_user (user_id, created_at),
  KEY idx_usa_earner (earner_id, created_at),
  KEY idx_usa_status (status, created_at),
  KEY idx_usa_ledger (ledger_id),
  CONSTRAINT fk_usa_commission FOREIGN KEY (source_commission_id) REFERENCES commissions (id) ON DELETE CASCADE,
  CONSTRAINT fk_usa_earner     FOREIGN KEY (earner_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_usa_user       FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_usa_package    FOREIGN KEY (package_id) REFERENCES packages (id) ON DELETE RESTRICT,
  CONSTRAINT chk_usa_level     CHECK (level BETWEEN 1 AND 10)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- 4. commissions stamp columns -----------------------------------
--    Capture whether the column already exists: the one-time stamp
--    below must run only on the first application, never on a re-run.
SET @had_comm_upline_processed := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'commissions'
    AND COLUMN_NAME = 'upline_support_processed_at');

SET @sql := IF(@had_comm_upline_processed = 0,
  'ALTER TABLE commissions ADD COLUMN upline_support_processed_at DATETIME NULL AFTER ledger_id',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'commissions' AND COLUMN_NAME = 'upline_support_total');
SET @sql := IF(@has = 0,
  'ALTER TABLE commissions ADD COLUMN upline_support_total DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER upline_support_processed_at',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- One-time stamp of commissions that existed before this feature: they
-- are marked processed with zero so there is no backfill.
SET @sql := IF(@had_comm_upline_processed = 0,
  'UPDATE commissions
      SET upline_support_processed_at = NOW(),
          upline_support_total = 0.00
    WHERE upline_support_processed_at IS NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. ewallet_ledger.ref_type -------------------------------------
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ewallet_ledger'
    AND COLUMN_NAME = 'ref_type' AND COLUMN_TYPE LIKE '%upline_support%');
SET @sql := IF(@has = 0,
  'ALTER TABLE ewallet_ledger MODIFY COLUMN ref_type
     ENUM(''commission'',''payout'',''transfer'',''topup'',''registration'',
          ''shop_order'',''adjustment'',''refund'',''unilevel'',''unilevel_reversal'',
          ''royalty'',''team_harvest'',''general_harvest'',''binary'',''binary_reversal'',
          ''upline_support'') NOT NULL',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 6. settings ----------------------------------------------------
INSERT INTO settings (key_name, value) VALUES ('upline_support_enabled', '0')
ON DUPLICATE KEY UPDATE key_name = key_name;

-- 7. default ladder for existing packages ------------------------
--    Only a package with no ladder rows is seeded, so a re-run never
--    overwrites an operator edit. The package switch stays off.
INSERT INTO package_upline_support_levels (package_id, level, percent)
SELECT p.id, v.level, v.percent
FROM packages p
JOIN (
            SELECT 1 AS level, 10.000 AS percent
  UNION ALL SELECT 2, 5.000
  UNION ALL SELECT 3, 2.000
  UNION ALL SELECT 4, 0.000
  UNION ALL SELECT 5, 0.000
  UNION ALL SELECT 6, 0.000
  UNION ALL SELECT 7, 0.000
  UNION ALL SELECT 8, 0.000
  UNION ALL SELECT 9, 0.000
  UNION ALL SELECT 10, 0.000
) v
WHERE NOT EXISTS (
  SELECT 1 FROM package_upline_support_levels l WHERE l.package_id = p.id
);
