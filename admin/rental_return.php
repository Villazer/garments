<?php
/**
 * Toga return screen. The client brings the official receipt (OR) and the toga rental form; the admin
 * clerk checks the condition. Only a manager or admin can enter the damage or lost amount.
 * Also shows a returned rental read-only (and lets a manager set a damage amount the clerk left open).
 */
require __DIR__ . '/_init.php';
$user = require_can('rentals.view');
require_once AUTH_ROOT . '/includes/toga_returns.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$r = $id > 0 ? tret_fetch($id) : null;
if (!$r) {
    staff_not_found();
}
$can_process = can('rentals.process', $user['role']);
$is_manager = can('orders.override', $user['role']);
$errors = [];
$form_error = '';
$posted = [];

if (is_post()) {
    require_can('rentals.process');
    csrf_require();
    $do = clean_str($_POST['do'] ?? '');
    if ($do === 'assess') {
        $res = tret_assess_damage($id, (int) $user['user_id'], $_POST['damage_amount'] ?? '');
        flash_set($res['ok'] ? 'success' : 'error', $res['message']);
        redirect('admin/rental_return.php', ['id' => $id]);
    }
    $posted = $_POST;
    $res = tret_return($id, (int) $user['user_id'], $_POST);
    if ($res['ok']) {
        flash_set('success', $res['message']);
        redirect('admin/rentals.php');
    }
    $errors = $res['errors'];
    $form_error = $res['message'];
    $r = tret_fetch($id) ?: $r;   // status may have changed under us
}

$today = tret_today();
$days_late = tret_days_late($r['due_date'], $today);
$suggested = tret_suggest_fine($r['due_date'], $today);
$can_return = tret_can_return($r);
$has_deposit = $r['deposit_amount'] !== null && (float) $r['deposit_amount'] > 0;
$payments = tret_payments((int) $r['order_id']);
[$status_label, $status_badge] = tret_status_info($r);
$pv = static fn(string $k, string $d = '') => e((string) ($posted[$k] ?? $d));
$fe = static fn(string $k) => isset($errors[$k]) ? '<p class="rn-field-error" role="alert">' . e($errors[$k]) . '</p>' : '';

$page_title = $can_return ? 'Return a toga' : 'Toga rental';
$nav_active = 'rentals';
require AUTH_ROOT . '/includes/staff_header.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/orders.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/rentals_area.css')) ?>">

<p><a href="<?= e(url('admin/rentals.php')) ?>">&larr; All toga rentals</a></p>

<section class="s6-card">
  <div class="rn-badge-row"><h2 style="margin:0"><?= e($r['student_name']) ?></h2><span class="badge <?= e($status_badge) ?>"><?= e($status_label) ?></span></div>
  <dl class="s6-dl">
    <dt>Student no.</dt><dd><?= e($r['student_no']) ?></dd>
    <dt>Course &amp; year</dt><dd><?= e(trim(($r['course_code'] ?? '') . ' ' . ($r['year_level'] ?? '')) ?: '—') ?></dd>
    <dt>Toga</dt><dd><?= e($r['item_name']) ?>, size <?= e($r['size_label']) ?></dd>
    <dt>Order</dt><dd><a href="<?= e(url('admin/order_view.php', ['id' => (int) $r['order_id']])) ?>"><?= e($r['order_ref']) ?></a> · slip <?= e($r['order_no']) ?></dd>
    <dt>OR number(s)</dt><dd><?= $payments ? e(implode(', ', array_column($payments, 'or_no'))) : '—' ?></dd>
    <dt>Released</dt><dd><?= e(format_datetime($r['released_at'])) ?></dd>
    <dt>Due date</dt><dd><?= $r['due_date'] ? e(format_date($r['due_date'])) : 'To be confirmed (graduation date not set for this course)' ?></dd>
    <dt>Deposit</dt><dd><?= $has_deposit ? e(money($r['deposit_amount'])) . ' (refundable)' : 'None' ?></dd>
    <dt>Today</dt><dd><?= e(format_date($today)) ?></dd>
    <dt>Days late</dt><dd><?= $can_return ? (int) $days_late : (int) $r['late_days'] ?></dd>
  </dl>
  <p><a class="btn btn-small" href="<?= e(url('admin/rental_form.php', ['id' => $id])) ?>">Toga rental form (print)</a></p>
</section>

<?php if ($can_return && $can_process): ?>
<section class="s6-card">
  <h2>Record the return</h2>
  <?php if ($form_error && !$errors): ?><p class="s6-flag s6-flag-overdue" role="alert"><?= e($form_error) ?></p><?php endif; ?>
  <?php if ($errors): ?><p class="s6-flag s6-flag-overdue" role="alert"><?= e($form_error) ?></p><?php endif; ?>
  <div class="rn-box<?= $days_late > 0 ? ' is-late' : '' ?>">
    <?php if ($days_late > 0): ?>
      <strong><?= (int) $days_late ?> day<?= $days_late === 1 ? '' : 's' ?> late.</strong>
      Suggested late fine: <strong><?= e(money($suggested)) ?></strong> (<?= e(money(tret_late_fine_per_day())) ?> per day). You may change the amount.
    <?php elseif (!$r['due_date']): ?>
      <strong>No due date is set yet</strong> (the graduation date of this student's course has not been entered), so no late fine is suggested.
      You can still record the return. A manager can set the date under Graduation dates.
    <?php else: ?>
      Returned on time. Late fine: <?= e(money(0)) ?>.
    <?php endif; ?>
  </div>
  <form method="post" action="<?= e(url('admin/rental_return.php', ['id' => $id])) ?>" class="rn-form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="do" value="return">

    <label>OR number of the original payment
      <small>From the official receipt the client brought with the toga rental form.</small>
      <input type="text" name="return_or_no" maxlength="30" required value="<?= $pv('return_or_no') ?>"></label>
    <?= $fe('return_or_no') ?>

    <label>Condition (checked by the admin clerk)
      <select name="condition" required>
        <option value="">Choose…</option>
        <?php foreach (tret_conditions() as $k => $l): ?>
          <option value="<?= e($k) ?>" <?= ($posted['condition'] ?? '') === $k ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
      </select></label>
    <?= $fe('condition') ?>
    <p class="rn-subtle">Good or needs cleaning: the toga goes back into stock. Damaged or lost: it is removed from stock.</p>

    <label>Late fine (₱)
      <small>Suggested from the due date; change it if the shop waives or adjusts it.</small>
      <input type="text" inputmode="decimal" name="late_fine" required value="<?= $pv('late_fine', number_format($suggested, 2, '.', '')) ?>"></label>
    <?= $fe('late_fine') ?>

    <?php if ($is_manager): ?>
      <label>Damage or lost amount (₱)
        <small>Only if the toga is damaged or lost. The price is decided by the manager and paid by the client.</small>
        <input type="text" inputmode="decimal" name="damage_amount" value="<?= $pv('damage_amount') ?>"></label>
    <?php else: ?>
      <label>Damage or lost amount (₱)
        <small>The manager decides the price. If the toga is damaged or lost, record the condition here and ask the manager to set the amount afterwards.</small>
        <input type="text" value="Set by a manager" disabled></label>
    <?php endif; ?>
    <?= $fe('damage_amount') ?>

    <?php if ($has_deposit): ?>
      <label>Deposit of <?= e(money($r['deposit_amount'])) ?> returned to the client?
        <select name="deposit_returned" required>
          <option value="">Choose…</option>
          <option value="1" <?= ($posted['deposit_returned'] ?? '') === '1' ? 'selected' : '' ?>>Yes, returned</option>
          <option value="0" <?= ($posted['deposit_returned'] ?? '') === '0' ? 'selected' : '' ?>>No (not returned)</option>
        </select></label>
      <?= $fe('deposit_returned') ?>
    <?php endif; ?>

    <div><button type="submit" class="btn btn-primary" data-confirm="Record this return? It cannot be undone from this screen.">Save return</button>
      <a class="btn" href="<?= e(url('admin/rentals.php')) ?>">Cancel</a></div>
  </form>
</section>

<?php elseif ($r['status'] === 'returned'): ?>
<section class="s6-card">
  <h2>Return record</h2>
  <dl class="s6-dl">
    <dt>Returned</dt><dd><?= e(format_datetime($r['returned_at'])) ?></dd>
    <dt>Condition</dt><dd><?= e(tret_conditions()[$r['condition_on_return']] ?? '—') ?></dd>
    <dt>OR number</dt><dd><?= e($r['return_or_no'] ?? '—') ?></dd>
    <dt>Days late</dt><dd><?= (int) $r['late_days'] ?></dd>
    <dt>Late fine</dt><dd><?= $r['late_fine_amount'] !== null ? e(money($r['late_fine_amount'])) : '—' ?></dd>
    <dt>Damage or lost amount</dt><dd><?= $r['damage_amount'] !== null ? e(money($r['damage_amount'])) . ' · set by ' . e($r['damage_assessed_by_name'] ?? '—') : '<span class="s6-muted">Not set</span>' ?></dd>
    <dt>Total penalty</dt><dd><strong><?= $r['penalty_amount'] !== null ? e(money($r['penalty_amount'])) : '—' ?></strong></dd>
    <dt>Deposit returned</dt><dd><?= $r['deposit_returned'] === null ? '—' : ((int) $r['deposit_returned'] === 1 ? 'Yes' : 'No') ?></dd>
  </dl>
  <?php if (in_array($r['condition_on_return'], ['damaged', 'lost'], true) && $r['damage_amount'] === null): ?>
    <?php if ($is_manager && $can_process): ?>
      <form method="post" action="<?= e(url('admin/rental_return.php', ['id' => $id])) ?>" class="rn-form">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="do" value="assess">
        <label>Damage or lost amount (₱) <small>Decided by the manager; paid by the client at the cashier.</small>
          <input type="text" inputmode="decimal" name="damage_amount" required></label>
        <div><button type="submit" class="btn btn-primary">Save amount</button></div>
      </form>
    <?php else: ?>
      <p class="rn-box">The damage or lost amount has not been set yet. A manager or administrator sets it on this page.</p>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php else: ?>
  <p class="s6-empty">This rental is <?= e(strtolower($status_label)) ?>, so there is nothing to return yet.</p>
<?php endif; ?>

<?php require AUTH_ROOT . '/includes/staff_footer.php'; ?>
