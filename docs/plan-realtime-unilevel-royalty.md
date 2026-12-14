# Plan — real-time unilevel, royalty product toggle and manual month close

**Status:** implemented on branch `p27-sweep`. Steps 1–5 shipped in code and step 6 added the tests and docs (2026-12-14). See [`phase-log.md`](phase-log.md), *Phase 29 — real-time unilevel, product royalty toggle and manual month close*.
**Date:** 2026-12-11
**Related:** [`cron.md`](cron.md), [`admin-guide.md`](admin-guide.md), [`runbook.md`](runbook.md), [`comp-plan_addons.md`](comp-plan_addons.md)

---

## 1. Purpose

This document records the rules we agreed on, and the files, tests and documents that must change to implement them. It is the reference for the build. There is no code in this document.

## 2. Agreed rules

1. Each product has a unilevel switch and a royalty switch.
2. Only enabled products count toward their own bonus.
3. Both switches are copied onto the order line when the order is created. A later switch change never affects an earlier sale.
4. Unilevel pays into the withdrawable wallet at payment confirmation. There is no pending stage and no delivery wait.
5. The monthly Active threshold counts paid **unilevel-enabled** lines only.
6. A paid order that contains an enabled-product line cannot be cancelled.
7. `unilevel_reversal_enabled` is removed. It has no job left.
8. A manual month-close button runs the unilevel close, then the royalty close.

Both conditions in rule 5 apply together: the order must be paid **and** the line must be unilevel-enabled.

## 3. Out of scope

- No replacement-order flow. The cancellation rule above is the protection, and a replacement feature can be designed later.
- No per-order royalty. Royalty stays monthly: the check and the payout happen in the same close.
- No rewrite of a closed month, a paid award or a saved snapshot.
- Historical QA files and evidence are records. They are not edited.

---

## 4. Data model — one migration

**New file:** `system/database/migrations/032_bonus_toggles_realtime.sql`

It does five things:

1. Add `products.royalty_enabled TINYINT(1) NOT NULL DEFAULT 0`.
2. Add `shop_order_items.unilevel_enabled TINYINT(1) NOT NULL DEFAULT 0`.
3. Add `shop_order_items.royalty_enabled TINYINT(1) NOT NULL DEFAULT 0`.
4. Backfill existing lines from the product's current switches:

   ```sql
   UPDATE shop_order_items oi
     JOIN products p ON p.id = oi.product_id
      SET oi.unilevel_enabled = p.unilevel_enabled,
          oi.royalty_enabled  = p.royalty_enabled;
   ```

5. Delete the removed setting:

   ```sql
   DELETE FROM settings WHERE key_name = 'unilevel_reversal_enabled';
   ```

Follow the existing migration style: guard each `ALTER TABLE` with an `information_schema` check, and keep the file safe to run twice.

**Also edit:**

- `system/database/schema.sql` — the three columns.
- `system/database/install.sql` — **do not hand-edit**. Regenerate it with `php bin/build_install_sql.php` after the schema and seed changes.
- `system/database/seeds/001_settings.sql` — remove the `unilevel_reversal_enabled` row.
- `system/database/seeds/003_products.sql` and `system/database/seeds/006_landing_products.sql` — only if they name columns explicitly. Check after the schema change. The new column has a default.

**Backfill note:** old order lines have no saved flags. The backfill copies the product state at migration time. There is no earlier per-order history to recover. This is a one-time choice.

---

## 5. Product royalty toggle

| File | Change |
|---|---|
| `system/database/schema.sql` | `royalty_enabled` column on `products` |
| `system/app/Models/Product.php` | add the column to `rowsFor()`; validation rule `required\|in:0,1` and label; write it in `save()` |
| `system/app/Controllers/AdminProductController.php` | read `royalty_enabled` in `save()`; add it to `defaults()` |
| `system/app/views/admin/products/form.php` | include the new card after `_unilevel` |
| **New** `system/app/views/admin/products/_royalty.php` | one card, one switch, no ladder |
| `system/app/views/admin/products/_rows.php` | a Royalty badge beside the Repeat badge |
| `system/app/views/shop/product/_bonus.php` | optional: show that the product pays royalty |

The existing unilevel switch stays as it is. It already gates the award inside `UnilevelService`.

**Naming:** `products.royalty_enabled` is the per-product switch. `settings.royalty_enabled` remains the global stream switch. They are different tables. Keep both names, and say which one a document means.

---

## 6. Order-line snapshots

| File | Change |
|---|---|
| `system/app/Services/OrderService.php` | `lockProducts()` select adds `royalty_enabled`; the line builder copies both switches into each line; `insertItems()` writes both columns |
| `system/app/Models/Order.php` | add `hasBonusLine(int $orderId, ?PDO $pdo = null): bool` — true when a line has either saved flag on |
| `system/app/Models/Order.php` | `items()` already returns `*`, so the flags travel with every line |

The snapshot is taken at **order creation**, not at payment. That matches "bought after the toggle was turned off".

---

## 7. Royalty volume filter

| File | Change |
|---|---|
| `system/app/Services/RoyaltyService.php` | `volumes()` adds `AND oi.royalty_enabled = 1` |

This one query feeds both the preview and the monthly evaluation. No other query sums royalty volume. Because it reads the line snapshot, a mid-month switch change splits the month correctly and never rewrites earlier sales.

**No change needed in:**

- `system/app/Models/RoyaltyRank.php` (it consumes `volumes()`);
- `system/bin/royalty_month_close.php` (it calls `RoyaltyService`);
- `docs/qa/tools/royalty-forced-month.php` (it re-dates a fixture, it does not insert lines).

---

## 8. Real-time unilevel credit

| File | Change |
|---|---|
| `system/app/Services/UnilevelService.php` | `onOrderPaid()` checks the **line** flag, then credits each award immediately |
| same | extract the credit loop from `releaseForOrder()` into a private `creditAwards()` used by both paths |
| same | `releaseForOrder()` and `releaseDue()` stay for legacy `pending` rows |
| same | `reversalEnabled()` removed; the reversal path runs unconditionally as a safety net |
| `system/app/Models/UnilevelAward.php` | no new status; insert `pending`, credit, then `markCredited()` |

Order of work inside the existing payment transaction:

1. Lock the order and check the stamp.
2. Build the drafts as today, but skip a line whose **saved** `unilevel_enabled` is not 1.
3. Insert each award as `pending`.
4. Sort by recipient, then award id.
5. Credit the wallet with `WalletService::credit(user, amount, 'unilevel', award_id, note, true)`.
6. Mark the award `credited` with `ledger_id` and `credited_at`.
7. Stamp the order and recompute `unilevel_total`.

**Idempotency** stays at three layers: the order stamp, the award event key, and the wallet's `(user, ref_type, ref_id, type)` key.

**Failure behavior:** if a wallet credit throws, the payment verification rolls back. This is deliberate. The operator retries the payment step. State this in the method comment.

---

## 9. Active rule change

| File | Change |
|---|---|
| `system/app/Models/UnilevelCycle.php` | `activeMap()` live query adds `AND oi.unilevel_enabled = 1` |
| same | `close()` aggregate adds the same filter |
| same | docblock: "personal purchases" becomes "paid unilevel-enabled purchases" |
| `system/bin/unilevel_month_close.php` | `close_project()` adds the same filter, so the dry run cannot disagree |
| same | doctor line and header comment |
| `system/app/Controllers/AdminSettingsController.php` | hint for `unilevel_active_threshold` |
| `system/app/views/admin/commissions/_repeat_periods.php` | the "qualified" label explains the new meaning |
| `system/app/views/admin/reports/_unilevel_periods.php` | the same |

Closed periods are not rewritten. The new rule applies from the current open month.

**Effect:** an upline who bought only non-unilevel products last month is not Active this month. Awards to that upline are written as `skipped` with the inactive reason.

---

## 10. Paid-order cancel block

| File | Change |
|---|---|
| `system/app/Models/Order.php` | `hasBonusLine()` (section 6) |
| `system/app/Services/PaymentService.php` | `cancelByAdmin()` refuses when `Order::isPaid($order)` and `hasBonusLine()` are both true |
| `system/app/Services/PaymentException.php` | new `cancelBonusLocked()` message |
| `system/app/Controllers/AdminOrderController.php` | context gets `cancel_blocked` and `cancel_block_reason`; `can_cancel` is false when blocked |
| `system/app/views/admin/orders/_cancel.php` | a third branch: locked card with the reason, no form |
| `system/app/views/admin/settings/_shop.php` | hint: cancellation never applies to paid bonus orders |

**No change** to `OrderService::cancelByMember()`. It only handles unpaid orders, which never produced a bonus. The block is about paid orders.

The refusal message names the rule, not a replacement action, because no replacement flow exists yet.

---

## 11. Remove `unilevel_reversal_enabled`

| File | Change |
|---|---|
| `system/app/Controllers/AdminSettingsController.php` | remove the entry from `REPEAT_TOGGLES`; update the docblock and the `unilevel_enabled`, `unilevel_hold_days` and `unilevel_release_enabled` hints |
| `system/database/migrations/032_…sql` | delete the setting row |
| `system/database/seeds/001_settings.sql` | remove the seed row |
| `system/app/Services/UnilevelService.php` | remove `reversalEnabled()`; keep `reverseForOrder()` unconditional |
| `system/app/views/admin/settings/_commissions_repeat.php` | copy only, because the switches come from data |
| `system/README.md` | remove the key from the settings table |

Rules, labels and section keys derive from `REPEAT_TOGGLES`, so one removal propagates to all three.

---

## 12. Manual month-close button

| File | Change |
|---|---|
| **New** `system/app/Services/MonthCloseService.php` | `run($limit, $maxBatches, $actorId)` |
| `system/app/Controllers/AdminSettingsController.php` | `monthClose()`, `monthCloseContext()`, new `settingsContext()` key, new `feedPayload()` fragment |
| `system/app/routes.php` | `['POST', '/admin/settings/month-close', [AdminSettingsController::class, 'monthClose'], 'admin']` |
| `system/app/routes_inventory.php` | matching extension row |
| **New** `system/app/views/admin/settings/_month_close.php` | the card |
| `system/app/views/admin/settings/index.php` | render the card after Royalty, outside every form |
| `system/app/views/admin/settings/_tabs.php` | add the section to the Commissions dropdown |

`MonthCloseService::run()`:

1. Take `CronLock('unilevel_month_close')`; return `skipped: locked` if busy.
2. Close each `UnilevelCycle::pendingPeriods()` with `UnilevelCycle::close()`.
3. Release that lock; take `CronLock('royalty_month_close')`.
4. Resume `RoyaltyPeriod::evaluatedPeriods()`, then close `RoyaltyPeriod::pendingPeriods()` with `RoyaltyService::close()`.
5. Write both `CronLog` lines with `trigger=admin`.
6. Return the summary.

**The card** shows the last log line of both jobs, the two royalty switches, and one button. It has CSRF and **no** `section` field, so the 14-form settings test stays correct.

**The controller** writes one `AuditLog` row (`month_close.run`) and redirects to `admin/settings#settings-month-close`.

**The live feed** must include the new fragment, or the card disappears on the first refresh.

---

## 13. Tests

### New files

| File | Covers |
|---|---|
| `system/tests/Cases/MonthCloseSettingsTest.php` | route and guard; card renders one form, CSRF and one button; locked run; success flash; second press no-op |
| `system/tests/Cases/UnilevelRealtimeTest.php` | replaces `UnilevelEscrowTest.php`; payment credits immediately; line switch off means no award; replay moves nothing |
| `system/tests/Cases/ProductBonusToggleTest.php` | product form, save, royalty volume filter, list badge |

### Updated files

| File | Why |
|---|---|
| `system/tests/Cases/UnilevelEngineTest.php` | credit at payment, cancel block, skipped reasons |
| `system/tests/Cases/UnilevelCycleTest.php` | Active counts unilevel lines only |
| `system/tests/Cases/UnilevelReleaseJobTest.php` | legacy pending release still works |
| `system/tests/Cases/UnilevelConfigurationTest.php` | switch removed; new hints |
| `system/tests/Cases/UnilevelFoundationTest.php` | settings list; job file checks |
| `system/tests/Cases/UnilevelMemberViewTest.php` | status copy; no pending |
| `system/tests/Cases/RoyaltyEngineTest.php` | volume filter |
| `system/tests/Cases/RoyaltyReportTest.php` | fixtures and totals |
| `system/tests/Cases/RoyaltyConfigurationTest.php` | product toggle wording if the card lists it |
| `system/tests/Cases/CancelSettingTest.php` | bonus-order block; setting removal |
| `system/tests/Cases/PaymentTest.php` | admin cancel refusal |
| `system/tests/Cases/AdminOrderLiveTest.php` | cancel card state |
| `system/tests/Cases/OrderViewTest.php` | locked cancel card |
| `system/tests/Cases/OrderTest.php` | line snapshots at checkout |
| `system/tests/Cases/ProductTest.php` | new column and validation |
| `system/tests/Cases/ProductViewTest.php` | new switch and badge |
| `system/tests/Cases/SettingsPageTest.php` | 14 forms stay 14; toggles count |
| `system/tests/Cases/SettingsTest.php` | removed key |
| `system/tests/Cases/AdminSettingsLiveTest.php` | new fragment; removed toggle |
| `system/tests/Cases/MigrationTest.php` | migration 032, backfill, deleted setting |
| `system/tests/Cases/InstallSqlTest.php` and `system/tests/Cases/SqlScriptTest.php` | regenerated bundle |
| `system/tests/Cases/RouterTest.php` | new route |
| `system/tests/bootstrap.php` | any helper that inserts order lines must set both flags; any helper that seeds the removed setting must drop it |
| `system/tests/smoke.ps1` | setting list, removed toggle, new card and route |

Every fixture that inserts `shop_order_items` directly must set the two flags, or the new royalty volume reads zero. Audit the test helpers first.

---

## 14. Docs to update

| File | Change |
|---|---|
| `docs/cron.md` | section 6 rewritten for real-time credit; section 7 product filter; new section 8 "Run the month close by hand" |
| `docs/admin-guide.md` | section 15 renamed and rewritten (real-time credit, no reversal switch); section 16 product switch and line snapshots; manual close |
| `docs/runbook.md` | schedule table, month-start steps, manual close path |
| `docs/comp-plan_addons.md` | sections 6 and 7 rule text |
| `system/README.md` | settings table, unilevel and royalty descriptions |
| `docs/phase-log.md` | append the change entry, per project convention |
| `docs/deploy.md` | short upgrade note: run the migration, rebuild the install bundle, no new cron entry required |

Do **not** edit the historical QA files or evidence under `docs/qa/`. They record what was true then.

---

## 15. Build and verification

```bash
cd system
php bin/build_install_sql.php
php bin/build_install_sql.php --check
php tests/run.php
php bin/wallet_reconcile.php
```

Then one manual pass:

1. Pay an e-wallet order for an enabled product.
2. Check the wallet credit and the ledger `ref_type = unilevel`.
3. Try the admin cancel. It must refuse.
4. Press the month-close button once.

---

## 16. Order of work

1. Migration, schema and install rebuild. No behavior change.
2. Product royalty switch and the royalty volume filter.
3. Active rule change.
4. Real-time credit **and** the cancel block **and** the switch removal — one release, because credit without the block leaks money.
5. Manual month-close button.
6. Tests and docs in the same release.

---

## 17. Open decision

Legacy `pending` awards. Two choices:

- leave them to the existing release job under delivery + hold; or
- add a one-time CLI (`bin/unilevel_release_legacy.php`) that credits every pending award after a review list, with no delivery requirement.

Recommendation: the second, run once, after a read-only list of the affected rows.

---

## 18. Risks

| Risk | Control |
|---|---|
| A product switch is turned off after a sale | the order-line snapshot keeps the sale's flags, so cancellation stays blocked and royalty volume keeps the sale |
| A wallet credit fails during payment | the payment transaction rolls back; the operator retries |
| A closed month is recalculated | the close never rewrites a header or an award; the rule applies to open months only |
| The manual button and cron overlap | both use the same `CronLock` names, so the second run skips |
| The manual button times out on free hosting | batches are bounded and resumable; a timeout leaves the month `evaluated` and the next press finishes it |
| Tests insert lines without flags | audit the helpers before the first test run (section 13) |
