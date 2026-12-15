# Changes from the Garment Shop interview sheet

## Install (in this order)
1. Back up the database (phpMyAdmin > Export).
2. phpMyAdmin > select `wmsu_garment_shop` > Import > `database/migrations/010_shop_interview_changes.sql`. Safe to run twice.
3. Copy these files into the project (same paths):
   `includes/toga_rules.php`, `includes/refunds.php`, `admin/refund_record.php`, `toga_request.php` (replaces the old one).
4. Apply the small edits below.
5. Set the graduation date: `UPDATE academic_periods SET graduation_date = 'YYYY-MM-DD' WHERE is_current = 1;`
   (until it is set, togas stay due at the end of the academic period).
6. Optional check: `php tests/interview/run_tests.php` (26 checks; needs a scratch copy of the database).

## What came from the sheet
| Sheet | Change |
|---|---|
| Q3 | `claim_period_days` = 10 |
| Q5 | online cap raised to 50 on uniforms (stock still limits); toga stays 1 |
| Q6 | already enforced (one active toga per student per period) |
| Q13 | one toga item per degree: Undergraduate, Master's, Doctoral, Juris Doctor, Medicine |
| Q14 | refundable deposit on graduate school togas only (`items.deposit_amount`) |
| Q15 | due = graduation date + 1 day (`academic_periods.graduation_date`, database trigger) |
| Q16 | `toga_late_fine_per_day` = 100; `tog_late_fine()` suggests days x 100; damage amount is typed by the manager |
| Q17 | new rental columns: `late_days`, `late_fine_amount`, `damage_amount`, `damage_assessed_by`, `return_or_no` |
| Q19 | alumni can apply (applicant type on the toga form, no year level needed) |
| Q20 | already works: damaged or lost togas are not put back in stock |
| Q26 | new `refunds` table + `admin/refund_record.php` (manager, client letter date required) |
| Q28 | `items.lead_time_days` = 10 for tailored items |
| Q29 | alteration item renamed "Minor Alteration - Hemming", pay at the cashier |

## Values NOT from the shop (replace them)
- Toga deposit PHP 1,000 (common refundable deposit at Philippine schools). Edit `items.deposit_amount`.
- Toga fees: Master's 500, Doctoral/JD/Medicine 600 (undergraduate stays at the old sample 350), sample stock 5 per size.
- Unpaid hold 48 hours (Q2 was blank), low-stock number 5 (Q9), slip format `OS-YYYY-0001` restarting yearly (Q22).
- Lost toga: treated like damage (the manager decides the amount). Q16 "Lost" was blank.
- Phone and email in `config/config.php` are still placeholders.

## Still your decision: Q1 / Q7 (view-only website?)
The sheet says first come, first served and "walk-in only" for everything. The migration leaves online
requests on (staff approval) and ends with a commented line. Remove the `--` in front of
`UPDATE items SET reservation_mode = 'none';` to make the website view-only.

## Small edits to existing files

**includes/catalog_data.php** - in `catalog_level_groups()`, add after the `'tertiary'` line:
```php
        'graduate'    => ['label' => 'Graduate School',                 'codes' => ['graduate']],
```

**item.php** - add near the top, after the bootstrap `require`:
```php
require_once __DIR__ . '/includes/toga_rules.php';
```
and replace these two list items in the toga information box:
```php
          <li>Rentals are due back at <?= e(item_term_text($period)) ?>.</li>
          <li>Ask the garment shop about the deposit and fees for damage or late return.</li>
```
with:
```php
          <?php foreach (tog_rules_summary() as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?>
```

**includes/track_lib.php** - two text changes:
- `' The toga deposit, rental fee details and return rules are confirmed by the Garment Shop.'`
  -> `' Return the toga the day after graduation. A late fine applies for each day late. Graduate school togas have a refundable deposit.'`
- `' Please return the toga on time. Return date, deposit and penalty rules are confirmed by the Garment Shop.'`
  -> `' Please return the toga the day after graduation. Bring your official receipt and the toga rental form.'`

**track.php** - replace `Toga deposit, rental fee details and return rules are confirmed by the Garment Shop.`
with `Return the toga the day after graduation. Late fine applies per day. Graduate school togas have a refundable deposit.`

**toga_confirmation.php** - add `require_once __DIR__ . '/includes/toga_rules.php';` after the other requires. Replace the whole
"Deposit and rental terms" alert paragraph (`<p>The deposit amount, final rental fee ... on this page.</p>`) with:
```php
    <ul style="margin:.3rem 0 0 1.2rem;padding:0"><?php foreach (tog_rules_summary() as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?></ul>
```

**admin/order_view.php**
1. Payment form: the receipt total for a graduate toga is fee + deposit. Replace
   `number_format((float) $order['total_amount'], 2, '.', '')` (in the `amount_paid` input) with
   `number_format((float) $order['total_amount'] + array_sum(array_column($rentals, 'deposit_amount')), 2, '.', '')`
   and change the deposit input's `value="<?= $o ? e(old('deposit_amount')) : '' ?>"` to
   `value="<?= $o ? e(old('deposit_amount')) : e(array_sum(array_column($rentals, 'deposit_amount')) ?: '') ?>"`.
2. Refund link: right after `<h2>Actions</h2>` add
```php
  <?php if ($payments && can('orders.override', $user['role'])): ?>
    <p class="s6-actions-row"><a class="btn" href="<?= e(url('admin/refund_record.php', ['id' => $id])) ?>">Record refund</a></p>
  <?php endif; ?>
```

**Toga return screen (Session 8 page that calls `sp_return_rental`)** - I could not see this file. Add:
- `require_once AUTH_ROOT . '/includes/toga_rules.php';`
- Show the suggested fine: `$fine = tog_late_fine($rental['due_date'], date('Y-m-d'));` ("3 days late x PHP 100 = PHP 300.00").
- Fields: return OR no. (`return_or_no`), condition, late fine (prefilled, editable), damage amount (manager only,
  `can('orders.override')`, saved with `damage_assessed_by`), deposit refunded yes/no.
- Pass late fine + damage as the `p_penalty` argument of `sp_return_rental`, and save the split in the new columns.
