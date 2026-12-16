<?php
/** Toga Rentals list: status tabs with counts, search, overdue highlight, link to the return screen. */
require __DIR__ . '/_init.php';
$user = require_can('rentals.view');
require_once AUTH_ROOT . '/includes/toga_returns.php';
require_once AUTH_ROOT . '/includes/toga_schedule.php';

$f = tret_read_filters($_GET);
$total = tret_count($f);
$p = paginate($total, 20, $f['page']);
$rows = tret_list($f, (int) $p['offset'], (int) $p['per_page']);
$counts = tret_counts();
$can_process = can('rentals.process');
$undated = tret_undated_count();
$base_q = tret_filter_query($f);
$tab_url = static fn(string $tab) => url('admin/rentals.php', array_filter(
    ['tab' => $tab !== 'released' ? $tab : null, 'q' => $f['q'] !== '' ? $f['q'] : null, 'overdue' => $f['overdue'] ?: null],
    static fn($v) => $v !== null
));

$page_title = 'Toga Rentals';
$nav_active = 'rentals';
require AUTH_ROOT . '/includes/staff_header.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/orders.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/rentals_area.css')) ?>">

<div class="s6-head">
  <p class="s6-muted"><?= (int) $total ?> rental<?= $total === 1 ? '' : 's' ?> found.
    Togas are due the day after graduation; the late fine is <?= e(money(tret_late_fine_per_day())) ?> per day.</p>
</div>

<?php if ($undated > 0): ?>
  <p class="rn-box" role="status"><strong><?= (int) $undated ?> open toga rental<?= $undated === 1 ? ' has' : 's have' ?> no due date yet</strong>
    because the graduation date of the student's course is not set.
    <a href="<?= e(url('admin/toga_schedule.php')) ?>"><?= can('orders.override') ? 'Set the graduation dates' : 'See the graduation dates (a manager sets them)' ?></a>.</p>
<?php else: ?>
  <p class="rn-subtle"><a href="<?= e(url('admin/toga_schedule.php')) ?>">Graduation dates by course</a></p>
<?php endif; ?>

<nav class="s6-tabs" aria-label="Filter by status">
  <?php foreach (tret_tabs() as $key => $label): ?>
    <a class="<?= $f['tab'] === $key ? 'is-active' : '' ?>" href="<?= e($tab_url($key)) ?>"><?= e($label) ?> <span><?= (int) $counts[$key] ?></span></a>
  <?php endforeach; ?>
</nav>

<form method="get" action="<?= e(url('admin/rentals.php')) ?>" class="s6-filters">
  <input type="hidden" name="tab" value="<?= e($f['tab']) ?>">
  <label>Search
    <input type="search" name="q" value="<?= e($f['q']) ?>" maxlength="60" placeholder="Student name, student no., order reference">
  </label>
  <label class="s6-check"><input type="checkbox" name="overdue" value="1" <?= $f['overdue'] ? 'checked' : '' ?>> Overdue only</label>
  <div class="s6-filter-actions">
    <button type="submit" class="btn btn-primary">Apply</button>
    <a class="btn" href="<?= e(url('admin/rentals.php', ['tab' => $f['tab']])) ?>">Reset</a>
  </div>
</form>

<?php if (!$rows): ?>
  <p class="s6-empty">No rentals match.</p>
<?php else: ?>
  <div class="s6-table-wrap">
    <table class="s6-table">
      <thead><tr><th>Student</th><th>Toga</th><th>Order</th><th>Status</th><th>Due date</th><th class="s6-num">Days late</th><th class="s6-num">Deposit</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
          [$label, $badge] = tret_status_info($r);
          $late = (int) $r['is_late'] === 1;
          $returned = $r['status'] === 'returned'; ?>
        <tr class="<?= $late ? 's6-row-overdue' : '' ?>">
          <td data-label="Student"><strong><?= e($r['student_name']) ?></strong><br><small class="s6-muted"><?= e($r['student_no']) ?></small></td>
          <td data-label="Toga"><?= e($r['item_name']) ?><br><small class="s6-muted">Size <?= e($r['size_label']) ?></small></td>
          <td data-label="Order"><a href="<?= e(url('admin/order_view.php', ['id' => (int) $r['order_id']])) ?>"><?= e($r['order_ref']) ?></a></td>
          <td data-label="Status"><span class="badge <?= e($badge) ?>"><?= e($label) ?></span>
            <?php if ($returned): ?><br><small class="s6-muted"><?= e(format_date($r['returned_at'])) ?> · <?= e(tret_conditions()[$r['condition_on_return']] ?? '') ?></small><?php endif; ?></td>
          <td data-label="Due date"><?= $r['due_date'] ? e(format_date($r['due_date'])) : '<span class="s6-muted">To be confirmed</span>' ?></td>
          <td data-label="Days late" class="s6-num"><?php
              if ($returned) { echo (int) $r['late_days']; }
              elseif ($late) { echo '<span class="s6-flag s6-flag-overdue">' . (int) $r['days_over'] . '</span>'; }
              else { echo '—'; } ?></td>
          <td data-label="Deposit" class="s6-num"><?= $r['deposit_amount'] !== null && (float) $r['deposit_amount'] > 0 ? e(money($r['deposit_amount'])) : '—' ?></td>
          <td>
            <?php if ($can_process && tret_can_return($r)): ?>
              <a class="btn btn-small btn-primary" href="<?= e(url('admin/rental_return.php', ['id' => (int) $r['rental_id']])) ?>">Return</a>
            <?php else: ?>
              <a class="btn btn-small" href="<?= e(url('admin/rental_return.php', ['id' => (int) $r['rental_id']])) ?>">View</a>
            <?php endif; ?>
            <?php if ($r['status'] !== 'cancelled'): ?>
              <a class="btn btn-small" href="<?= e(url('admin/rental_form.php', ['id' => (int) $r['rental_id']])) ?>">Form</a>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination_links($p, 'admin/rentals.php', $base_q) ?>
<?php endif; ?>

<?php require AUTH_ROOT . '/includes/staff_footer.php'; ?>
