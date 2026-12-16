# Manual edits for files that were NOT replaced

The zip adds new files only. These existing files need small edits (copy exactly).
`admin/settings.php`, `includes/toga_rules.php`, `includes/refunds.php`, `admin/refund_record.php` and migration 010 were not
attached, so nothing in them was changed or read.

## A. admin/order_view.php (tailoring measurements, toga form links, sign-off)

1. Right after `require_once AUTH_ROOT . '/includes/orders.php';` add:
```php
require_once AUTH_ROOT . '/includes/measurements.php';
require_once AUTH_ROOT . '/includes/toga_returns.php';
require_once AUTH_ROOT . '/includes/shop_switches.php';
```
2. In the POST block, right after the closing `}` of `if ($do === 'note') { ... }`, add:
```php
    if ($do === 'measure') {
        $oi = (int) ($_POST['order_item_id'] ?? 0);
        $values = is_array($_POST['m'] ?? null) ? $_POST['m'] : [];
        $res = meas_save($id, $oi, (int) $user['user_id'], clean_str($_POST['kind'] ?? ''), clean_str($_POST['unit'] ?? ''), $values);
        if (!$res['ok']) {
            $_SESSION['meas_old'] = ['order_item_id' => $oi, 'kind' => clean_str($_POST['kind'] ?? ''), 'unit' => clean_str($_POST['unit'] ?? ''), 'values' => $values];
        }
        flash_set($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('admin/order_view.php', ['id' => $id]);
    }
```
3. Directly after the **Items** section (the first `</section>` that follows `<h2>Items</h2>`; it ends just before `<?php if ($payments): ?>`), add:
```php
<?php require __DIR__ . '/_order_extras.php'; ?>
```
4. (Optional, makes the claim form ask for the sign-off when the setting is on.) In the claim form, find
`<select name="oic_manager_id"><option value="">— <?= $order['oic_name']` and change the start of that tag to
`<select name="oic_manager_id" <?= manager_signoff_required() && !$order['oic_name'] ? 'required' : '' ?>><option value="">— <?= $order['oic_name']`
(the rest of the line stays the same). The server enforces the rule even without this edit.

## B. includes/orders.php (manager sign-off)
1. Under `const ORD_DEFAULT_SLIP_FORMAT = ...;` add: `require_once __DIR__ . '/shop_switches.php';`
2. In `ord_prepare_claim()`, right after the statement that sets `$oic` (it ends with `: null);`) add:
```php
    if ($problem = manager_signoff_problem($oic)) {
        throw new DomainException($problem);
    }
```
The check uses the OIC-Manager chosen on the claim form, or the one already on the slip. The clerk can still issue the slip.

## C. View-only mode: public pages
1. `includes/shop_switches.php` is already in the zip. In each of these files add **one line right after the `require ... catalog_bootstrap.php;` line**:
   - `reserve.php`, `checkout.php`, `toga_request.php`, `waitlist.php`:
     ```php
     require_once __DIR__ . '/includes/shop_switches.php'; online_guard_page();
     ```
   - `reserve_add.php` (POST only):
     ```php
     require_once __DIR__ . '/includes/shop_switches.php'; online_guard_post();
     ```
   - `item.php`: add `require_once __DIR__ . '/includes/shop_switches.php'; $online_open = online_requests_open();` and replace the line
     `<?php if ($state === 'out' && !$is_walkin): ?>` with
     ```php
     <?php if (!$online_open && !$is_walkin): ?>
                   <span class="cat-muted">Please visit the shop</span>
     <?php elseif ($state === 'out' && !$is_walkin): ?>
     ```
2. Menu links. `includes/helpers.php`, function `public_nav_items()`: change `return [` to `$items = [`, and before the final `}` add
   (if Session 8 changed the toga key or added reserve/waitlist entries, unset those keys too):
   ```php
       require_once __DIR__ . '/shop_switches.php';
       if (!online_requests_open()) {
           unset($items['toga']);
       }
       return $items;
   ```
   `includes/public5_common.php`, function `s5_public_links()`: change `return [` to `$links = [`, and before the final `}` add:
   ```php
       require_once __DIR__ . '/shop_switches.php';
       if (!online_requests_open()) {
           $links = array_values(array_filter($links, static fn($l) => !in_array($l['href'], ['reserve.php', 'toga_request.php', 'waitlist.php'], true)));
       }
       return $links;
   ```
3. `index.php` hero button "See toga rental" still opens the catalog (view-only), which is fine.

## D. admin/settings.php (the switch)
`admin/online_mode.php` is a working admin-only page for the switch and is the reliable way to use it now (open it by URL or link it from Settings).
To put the same checkbox inside `admin/settings.php`, save this setting with the page's existing save code:
key `online_requests_open`, type `bool`, value `1` when the box is ticked and `0` when not, label "Accept online requests (reservations, toga requests, waitlist)".
If Session 9 already added a "reservations open/closed" setting, either reuse that key in `shop_switches.php` (function `online_requests_open()`) or keep both.
Also add `require_manager_signoff` (bool) the same way if you want it editable there; until then change it in phpMyAdmin.

## E. Migration
Run `database/migrations/011_rentals_area_and_switches.sql` (phpMyAdmin > Import). It only inserts two settings and is safe to run twice.

## F. Graduation dates per course (migration 012)
1. Run `database/migrations/012_toga_graduation_dates_by_course.sql` AFTER 010 and 011 (phpMyAdmin > Import; safe to run twice).
   **It changes behaviour:** a toga with no known graduation date now has NO due date ("to be confirmed") instead of the old guess of
   "end of the academic period". Open rentals are re-computed when you import it, so any that relied on that guess lose their due date until
   a graduation date is entered. The overdue job and late fines skip rentals with no due date.
2. Open **Toga Rentals > Graduation dates by course** (`admin/toga_schedule.php`) and enter each department's date (a manager or admin can save;
   clerks can only look). Courses without their own date use the "default date for the whole period".
   The page and the rentals list both warn when open togas have no due date.
3. No change is needed in `toga_lib.php`: the database triggers set the due date of every new rental from the student's course, and update it
   when the student's course is filled in later. Your `toga_rules.php` is also unchanged (`tog_late_fine()` returning an array is handled).
4. Public text. `tog_rules_summary()` in `includes/toga_rules.php` prints one period-wide return date, which is wrong when courses graduate on
   different days. Replace the line `$due  = $grad ? ' (' . format_date(...) . ')' : '';` with `$due = '';` and the sentence
   `'Return the toga on ' . $when . $due . '.',` with
   `'Return the toga on ' . $when . ' of your course. The Garment Shop will tell you the date.',`
5. Optional link: staff_nav.php was left alone, so reach the page from the "Graduation dates by course" link on the Toga Rentals screen.
