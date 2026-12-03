-- =============================================================
--  EcoWealth — Phase 9 demo tree, wallets and codes (plan §4.5)
--
--  The sponsor chain the tests and the UAT script walk:
--
--      admin  (company / root account, no package)
--        └── juan      Package A · active   ← root associate
--              └── maria   Package A · active
--                    ├── peter   Package A · active
--                    ├── sarah   Package A · active
--                    └── david   Package B · pending (awaits activation)
--
--  There is NO binary tree: every relationship is users.sponsor_id.
--
--  Wallets (plan §4.5: juan / maria / peter carry a mixed balance)
--    juan   ₱2,000.00 total / ₱1,500.00 withdrawable
--    maria  ₱1,000.00 total /   ₱800.00 withdrawable
--    peter    ₱500.00 total /   ₱400.00 withdrawable
--  Each balance is written with the ledger row that backs it, so
--  bin/wallet_reconcile.php stays clean (the Phase 5 note said the
--  demo balances would arrive together with the demo tree).
--
--  Demo registration codes (printed here so they can be used by hand):
--    DEMO-PKGA-2A7K   Package A, unused, expires in 90 days
--    DEMO-PKGB-3B8L   Package B, unused, expires in 90 days
--    DEMO-EXPD-4C9M   Package A, expired (negative tests only)
--
--  Credentials: every demo member signs in with Demo@1234.
--
--  Idempotent: an existing account is never overwritten, the wallet
--  ledger rows carry fixed reference ids that the ledger's unique key
--  collapses on a re-run, and a code is only inserted once. Values
--  are read into session variables first because MySQL forbids an
--  INSERT whose subquery selects from the table being inserted into.
--
--  This is demo data, not configuration: replace or remove it before
--  a production install (see the go-live checklist).
-- =============================================================

SET NAMES utf8mb4;

-- -------------------------------------------------------------
-- 1. Lookups used by the inserts below
-- -------------------------------------------------------------
SET @admin_id := (SELECT id FROM users WHERE username = 'admin' ORDER BY id LIMIT 1);
SET @pkg_a    := (SELECT id FROM packages WHERE slug = 'package-a' LIMIT 1);
SET @pkg_b    := (SELECT id FROM packages WHERE slug = 'package-b' LIMIT 1);

-- -------------------------------------------------------------
-- 2. Demo members (juan → maria → peter / sarah / david)
--    Each row is only created when the username is free.
-- -------------------------------------------------------------
INSERT INTO users
  (username, email, password_hash, full_name, phone, role, member_status,
   package_id, sponsor_id, referral_code, reg_payment_method, activated_at,
   is_active, ewallet_balance, withdrawable_balance)
VALUES
  (
    'juan', 'juan@demo.local',
    '$2y$10$0rytMfLB7wZLyPOBwG9EBuDN3bnZ2IpHquXH85tFyOH0gkc1MDbr6',
    'Juan Dela Cruz', '09170000001', 'member', 'active',
    @pkg_a, @admin_id, 'JUAN0001', 'code', NOW(), 1, 2000.00, 1500.00
  )
ON DUPLICATE KEY UPDATE username = username;

SET @juan_id := (SELECT id FROM users WHERE username = 'juan' ORDER BY id LIMIT 1);

INSERT INTO users
  (username, email, password_hash, full_name, phone, role, member_status,
   package_id, sponsor_id, referral_code, reg_payment_method, activated_at,
   is_active, ewallet_balance, withdrawable_balance)
VALUES
  (
    'maria', 'maria@demo.local',
    '$2y$10$0rytMfLB7wZLyPOBwG9EBuDN3bnZ2IpHquXH85tFyOH0gkc1MDbr6',
    'Maria Santos', '09170000002', 'member', 'active',
    @pkg_a, @juan_id, 'MARI0001', 'code', NOW(), 1, 1000.00, 800.00
  )
ON DUPLICATE KEY UPDATE username = username;

SET @maria_id := (SELECT id FROM users WHERE username = 'maria' ORDER BY id LIMIT 1);

INSERT INTO users
  (username, email, password_hash, full_name, phone, role, member_status,
   package_id, sponsor_id, referral_code, reg_payment_method, activated_at,
   is_active, ewallet_balance, withdrawable_balance)
VALUES
  (
    'peter', 'peter@demo.local',
    '$2y$10$0rytMfLB7wZLyPOBwG9EBuDN3bnZ2IpHquXH85tFyOH0gkc1MDbr6',
    'Peter Reyes', '09170000003', 'member', 'active',
    @pkg_a, @maria_id, 'PETE0001', 'code', NOW(), 1, 500.00, 400.00
  )
ON DUPLICATE KEY UPDATE username = username;

INSERT INTO users
  (username, email, password_hash, full_name, phone, role, member_status,
   package_id, sponsor_id, referral_code, reg_payment_method, activated_at,
   is_active, ewallet_balance, withdrawable_balance)
VALUES
  (
    'sarah', 'sarah@demo.local',
    '$2y$10$0rytMfLB7wZLyPOBwG9EBuDN3bnZ2IpHquXH85tFyOH0gkc1MDbr6',
    'Sarah Lim', '09170000004', 'member', 'active',
    @pkg_a, @maria_id, 'SARA0001', 'code', NOW(), 1, 0.00, 0.00
  )
ON DUPLICATE KEY UPDATE username = username;

INSERT INTO users
  (username, email, password_hash, full_name, phone, role, member_status,
   package_id, sponsor_id, referral_code, reg_payment_method,
   is_active, ewallet_balance, withdrawable_balance)
VALUES
  (
    'david', 'david@demo.local',
    '$2y$10$0rytMfLB7wZLyPOBwG9EBuDN3bnZ2IpHquXH85tFyOH0gkc1MDbr6',
    'David Tan', '09170000005', 'member', 'pending',
    NULL, @maria_id, 'DAVI0001', 'pending', 1, 0.00, 0.00
  )
ON DUPLICATE KEY UPDATE username = username;

-- -------------------------------------------------------------
-- 2b. Approved activation rows for the four paid demo members.
--
--    The Harvest gate (HarvestQueue::ACTIVE_BUYER) calls a member an
--    active buyer only when an approved activation carries the package,
--    so "active with Package A" is not enough on its own. These rows
--    give juan, maria, peter and sarah the purchase a real code
--    activation would have written, reviewed at their activated_at.
--    Idempotent: a member that already has an activation is skipped.
-- -------------------------------------------------------------
INSERT INTO activations
  (user_id, package_id, amount, payment_method, status, reviewed_by,
   reviewed_at, commission_processed_at)
SELECT u.id, u.package_id, p.price, 'code', 'approved', @admin_id,
       COALESCE(u.activated_at, NOW()), COALESCE(u.activated_at, NOW())
  FROM users u
  JOIN packages p ON p.id = u.package_id
 WHERE u.username IN ('juan', 'maria', 'peter', 'sarah')
   AND u.role = 'member'
   AND u.package_id IS NOT NULL
   AND NOT EXISTS (
         SELECT 1 FROM activations a WHERE a.user_id = u.id
       );

-- -------------------------------------------------------------
-- 3. Demo wallet ledger rows.
--
--    The balance lives on `users`; the ledger row is the immutable
--    record WalletService would have written. The fixed reference
--    ids (9001–9003, ref_type `adjustment`) make a re-run a no-op
--    through uq_ewallet_idempotency.
-- -------------------------------------------------------------
INSERT INTO ewallet_ledger
  (user_id, type, amount, balance_after, withdrawable_after, ref_type, ref_id, note)
SELECT u.id, 'credit', u.ewallet_balance, u.ewallet_balance, u.withdrawable_balance,
       'adjustment', 9001, 'Demo wallet seed (plan §4.5)'
  FROM users u
 WHERE u.username = 'juan'
ON DUPLICATE KEY UPDATE note = note;

INSERT INTO ewallet_ledger
  (user_id, type, amount, balance_after, withdrawable_after, ref_type, ref_id, note)
SELECT u.id, 'credit', u.ewallet_balance, u.ewallet_balance, u.withdrawable_balance,
       'adjustment', 9002, 'Demo wallet seed (plan §4.5)'
  FROM users u
 WHERE u.username = 'maria'
ON DUPLICATE KEY UPDATE note = note;

INSERT INTO ewallet_ledger
  (user_id, type, amount, balance_after, withdrawable_after, ref_type, ref_id, note)
SELECT u.id, 'credit', u.ewallet_balance, u.ewallet_balance, u.withdrawable_balance,
       'adjustment', 9003, 'Demo wallet seed (plan §4.5)'
  FROM users u
 WHERE u.username = 'peter'
ON DUPLICATE KEY UPDATE note = note;

-- -------------------------------------------------------------
-- 3b. Binary placement tree (Phase 22C, decision D-24).
--     Idempotent: fills only empty slots for the demo usernames;
--     the company root is created lazily by the first placement.
--     Runs after the demo members so every username exists.
--
--     admin  (root, state=root, depth 0, path '')
--       ├─ L  juan        (depth 1, path L)
--       │  ├─ L  maria    (depth 2, path LL)
--       │  │  ├─ L  peter (depth 3, path LLL)
--       │  │  ├─ R  sarah (depth 3, path LLR)
--       │  │  └─   david  (pending, depth 2, path LR)
--       └─   (right slot free)
-- -------------------------------------------------------------

-- Company root (the primary admin account).
INSERT INTO binary_nodes
  (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
SELECT u.id, NULL, NULL, u.id, 0, '', 'root', NOW(), u.id
  FROM users u
 WHERE u.username = 'admin'
   AND u.role = 'admin'
   AND u.is_active = 1
   AND NOT EXISTS (
         SELECT 1 FROM binary_nodes bn WHERE bn.user_id = u.id
       )
LIMIT 1;

SET @admin_id := (SELECT id FROM users WHERE username = 'admin' LIMIT 1);
SET @juan_id  := (SELECT id FROM users WHERE username = 'juan'  LIMIT 1);
SET @maria_id := (SELECT id FROM users WHERE username = 'maria' LIMIT 1);
SET @peter_id := (SELECT id FROM users WHERE username = 'peter' LIMIT 1);
SET @sarah_id := (SELECT id FROM users WHERE username = 'sarah' LIMIT 1);
SET @david_id := (SELECT id FROM users WHERE username = 'david' LIMIT 1);

-- juan under admin, left.
INSERT INTO binary_nodes
  (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
SELECT @juan_id, @admin_id, 'left', @admin_id, 1, 'L', 'placed', NOW(), @admin_id
 WHERE @juan_id IS NOT NULL AND @admin_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE user_id = @juan_id)
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE upline_id = @admin_id AND side = 'left')
LIMIT 1;

-- maria under juan, left.
INSERT INTO binary_nodes
  (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
SELECT @maria_id, @juan_id, 'left', @admin_id, 2, 'LL', 'placed', NOW(), @admin_id
 WHERE @maria_id IS NOT NULL AND @juan_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE user_id = @maria_id)
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE upline_id = @juan_id AND side = 'left')
LIMIT 1;

-- peter under maria, left.
INSERT INTO binary_nodes
  (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
SELECT @peter_id, @maria_id, 'left', @admin_id, 3, 'LLL', 'placed', NOW(), @admin_id
 WHERE @peter_id IS NOT NULL AND @maria_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE user_id = @peter_id)
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE upline_id = @maria_id AND side = 'left')
LIMIT 1;

-- sarah under maria, right.
INSERT INTO binary_nodes
  (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
SELECT @sarah_id, @maria_id, 'right', @admin_id, 3, 'LLR', 'placed', NOW(), @admin_id
 WHERE @sarah_id IS NOT NULL AND @maria_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE user_id = @sarah_id)
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE upline_id = @maria_id AND side = 'right')
LIMIT 1;

-- david under juan, right.
INSERT INTO binary_nodes
  (user_id, upline_id, side, root_id, depth, path, state, placed_at, placed_by)
SELECT @david_id, @juan_id, 'right', @admin_id, 2, 'LR', 'placed', NOW(), @admin_id
 WHERE @david_id IS NOT NULL AND @juan_id IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE user_id = @david_id)
   AND NOT EXISTS (SELECT 1 FROM binary_nodes WHERE upline_id = @juan_id AND side = 'right')
LIMIT 1;

-- -------------------------------------------------------------
-- 4. Demo registration codes (format ABCD-EFGH-JKLM)
--    Codes are sold offline; the row is the auditable record.
-- -------------------------------------------------------------
INSERT INTO reg_codes
  (code, package_id, price, code_type, status, created_by, expires_at)
SELECT 'DEMO-PKGA-2A7K', p.id, p.price, 'registration', 'unused', @admin_id,
       DATE_ADD(CURDATE(), INTERVAL 90 DAY)
  FROM packages p
 WHERE p.slug = 'package-a'
ON DUPLICATE KEY UPDATE code = code;

INSERT INTO reg_codes
  (code, package_id, price, code_type, status, created_by, expires_at)
SELECT 'DEMO-PKGB-3B8L', p.id, p.price, 'registration', 'unused', @admin_id,
       DATE_ADD(CURDATE(), INTERVAL 90 DAY)
  FROM packages p
 WHERE p.slug = 'package-b'
ON DUPLICATE KEY UPDATE code = code;

INSERT INTO reg_codes
  (code, package_id, price, code_type, status, created_by, expires_at)
SELECT 'DEMO-EXPD-4C9M', p.id, p.price, 'registration', 'expired', @admin_id,
       DATE_SUB(CURDATE(), INTERVAL 1 DAY)
  FROM packages p
 WHERE p.slug = 'package-a'
ON DUPLICATE KEY UPDATE code = code;
