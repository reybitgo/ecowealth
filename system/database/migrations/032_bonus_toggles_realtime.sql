-- =============================================================
--  Phase 29 migration — bonus product toggles and line snapshots
--
--  Applies to a Phase 28 database and adds:
--
--    products.royalty_enabled           the per-product Royalty switch
--    shop_order_items.unilevel_enabled  a copy of the product switch at
--                                       order creation
--    shop_order_items.royalty_enabled   the same copy for Royalty
--
--  Backfill: every existing line copies the product's current switches.
--  There is no earlier per-order history to recover, so this is a
--  one-time choice. The copy runs only when `unilevel_enabled` is added,
--  so applying the file again never rewrites a saved snapshot.
--
--  settings.unilevel_reversal_enabled is deleted. The real-time unilevel
--  path has no reversal job left, so the switch has nothing to govern.
--
--  Idempotent: each ALTER TABLE is guarded by information_schema, the
--  backfill runs on the first application only, and the DELETE is a
--  no-op when the row is already gone.
--
--      mysql -u root <db> < database/migrations/032_bonus_toggles_realtime.sql
-- =============================================================

SET NAMES utf8mb4;

-- 1. products.royalty_enabled — the per-product Royalty switch ------
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'royalty_enabled');
SET @sql := IF(@has = 0,
  'ALTER TABLE products
     ADD COLUMN royalty_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER binary_enabled',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. shop_order_items.unilevel_enabled — the saved line snapshot ----
--    Capture whether the column already exists: the backfill below must
--    run only on the first application, never on a later re-run.
SET @had_line_unilevel := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'shop_order_items'
    AND COLUMN_NAME = 'unilevel_enabled');

SET @sql := IF(@had_line_unilevel = 0,
  'ALTER TABLE shop_order_items
     ADD COLUMN unilevel_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER base_total',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. shop_order_items.royalty_enabled — the saved line snapshot -----
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'shop_order_items'
    AND COLUMN_NAME = 'royalty_enabled');

SET @sql := IF(@has = 0,
  'ALTER TABLE shop_order_items
     ADD COLUMN royalty_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER unilevel_enabled',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. one-time backfill from the product's current switches ----------
--    A re-run skips this step, so a product switch changed after the
--    migration can never rewrite an earlier sale.
SET @sql := IF(@had_line_unilevel = 0,
  'UPDATE shop_order_items oi
     JOIN products p ON p.id = oi.product_id
      SET oi.unilevel_enabled = p.unilevel_enabled,
          oi.royalty_enabled  = p.royalty_enabled',
  'DO 0');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. the removed reversal switch ------------------------------------
DELETE FROM settings WHERE key_name = 'unilevel_reversal_enabled';
