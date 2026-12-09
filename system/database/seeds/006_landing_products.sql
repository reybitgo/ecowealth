-- =============================================================
--  EcoWealth — the landing-page product line (Phase 28)
--
--  The public landing page (repo-root index.php) renders its product
--  line from the `products` table. This seed gives the eight cards the
--  same words and images the static landing page used to carry, so the
--  page looks the same while an administrator now edits it in
--  Admin → Products.
--
--  The three rows that already exist (EW-IMMUNE, EW-SPIRULINA,
--  EW-STONE) are updated in place: their slug, price and stock stay as
--  they are. The five missing products are added with price 0.00 and
--  stock 0 — set the real values before selling anything.
--
--  The demo rows that are not on the landing page are set inactive, so
--  the page shows exactly these eight. They stay in the table because
--  the package contents still reference them.
--
--  Idempotent: keyed on the SKU, never creates a duplicate, never
--  overwrites an edited slug.
--
--      mysql -u root <db> < database/seeds/006_landing_products.sql
-- =============================================================

SET NAMES utf8mb4;

INSERT INTO products
  (sku, name, slug, price, stock, image_url, short_description, category,
   pack_size, description, status, sort_order)
VALUES
  (
    'EW-PURPLE', 'Organic Herbal Coffee', 'organic-herbal-coffee', 0.00, 0,
    'assets/img/products/purple-coffee.webp',
    'with Purple Corn', 'Herbal coffee', '10 sachets · 21 g',
    'Purple corn, coffee bean, agaricus, ginseng, beetroot, gotu kola, maca root, mangosteen, moringa and stevia.',
    'active', 10
  ),
  (
    'EW-COLLAGEN', 'Collagen Premium Coffee', 'collagen-premium-coffee', 0.00, 0,
    'assets/img/products/collagen-coffee.webp',
    'with Glutathione', 'Premium coffee', '10 sachets · 21 g',
    'Collagen, glutathione, coffee bean, agaricus, grapeseed, gotu kola, mangosteen and stevia.',
    'active', 20
  ),
  (
    'EW-INSULIN', 'Insulin Herbal Coffee', 'insulin-herbal-coffee', 0.00, 0,
    'assets/img/products/insulin-coffee.webp',
    'with Stevia', 'Herbal coffee', '10 sachets · 21 g',
    'Insulin plant, ampalaya, banaba, serpentina, turmeric, moringa and stevia.',
    'active', 30
  ),
  (
    'EW-IMMUNE', 'Immune Booster', 'immune-booster', 0.00, 0,
    'assets/img/products/immune-booster.webp',
    'Capsule supplement', 'Supplement', '500 mg · 100 caps',
    'A daily capsule food supplement in the EcoWealth wellness range.',
    'active', 40
  ),
  (
    'EW-SPIRULINA', 'Spirulina Capsule', 'spirulina', 0.00, 0,
    'assets/img/products/spirulina.webp',
    'Capsule supplement', 'Supplement', '500 mg · 100 caps',
    'Spirulina in capsule form, a protein-rich food supplement.',
    'active', 50
  ),
  (
    'EW-STONE', 'Stone Buster', 'stone-buster', 0.00, 0,
    'assets/img/products/stone-buster.webp',
    'Herbal blend', 'Supplement', '300 mg · 100 caps',
    'Chanca piedra, sambong, banaba, bignay and ampalaya in capsule form.',
    'active', 60
  ),
  (
    'EW-VITC', 'Vitamin C', 'vitamin-c', 0.00, 0,
    'assets/img/products/vitamin-c.webp',
    'Calcium Ascorbate + Zinc', 'Supplement', '500 mg · 100 caps',
    'Calcium ascorbate with zinc, complemented by rosehip and guava.',
    'active', 70
  ),
  (
    'EW-EYE', 'Eye Drops', 'eye-drops', 0.00, 0,
    'assets/img/products/eye-drops.webp',
    'Ionic trace minerals', 'Eye care', 'Daily care',
    'Oxygenated water with ionic trace minerals for tired, screen-strained eyes.',
    'active', 80
  )
ON DUPLICATE KEY UPDATE
  name              = VALUES(name),
  image_url         = VALUES(image_url),
  short_description = VALUES(short_description),
  category          = VALUES(category),
  pack_size         = VALUES(pack_size),
  description       = VALUES(description),
  status            = VALUES(status),
  sort_order        = VALUES(sort_order);

-- The rest of the starter catalogue is not on the landing page.
UPDATE products
   SET status = 'inactive'
 WHERE sku IN ('EW-COFFEE', 'EW-SERPENTINA', 'EW-KOJIC', 'EW-COLONICS');
