-- =============================================================
--  Phase 28 migration — product fields for the landing page
--
--  The public landing page (repo-root index.php) renders the product
--  line from `products`. Two presentation fields belong to the same
--  row so an administrator edits them in Admin → Products:
--
--    category   the card label ("Herbal coffee", "Supplement", …)
--    pack_size  the card chip ("10 sachets · 21 g", "500 mg · 100 caps")
--
--  No other table changes. The storefront ignores both fields.
--
--  Idempotent: each column is guarded by information_schema, so
--  running the file twice changes nothing.
--
--      mysql -u root <db> < database/migrations/031_product_landing_fields.sql
-- =============================================================

SET NAMES utf8mb4;

SET @has_category := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'products'
    AND COLUMN_NAME = 'category');

SET @sql := IF(@has_category = 0,
  'ALTER TABLE products ADD COLUMN category VARCHAR(80) NULL AFTER short_description',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @has_pack := (SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'products'
    AND COLUMN_NAME = 'pack_size');

SET @sql := IF(@has_pack = 0,
  'ALTER TABLE products ADD COLUMN pack_size VARCHAR(80) NULL AFTER category',
  'DO 0');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
