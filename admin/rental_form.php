<?php
/** Printable Toga Rental Form: student, toga, size, fee, deposit, due date, late-fine rule, signature lines. */
require __DIR__ . '/_init.php';
$user = require_can('rentals.view');
require_once AUTH_ROOT . '/includes/toga_returns.php';

$id = (int) ($_GET['id'] ?? 0);
$r = $id > 0 ? tret_fetch($id) : null;
if (!$r || $r['status'] === 'cancelled') {
    staff_not_found();
}
$payments = tret_payments((int) $r['order_id']);
$fee = $r['rental_fee'] !== null ? $r['rental_fee'] : $r['unit_price'];   // rentals.rental_fee when set, else the price on the order line
$has_deposit = $r['deposit_amount'] !== null && (float) $r['deposit_amount'] > 0;
$per_day = tret_late_fine_per_day();
$main_css = config('ui.main_css', 'css/app.css');
$issued_by = db_value('SELECT full_name FROM users WHERE user_id = ?', [(int) $user['user_id']]);
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Toga rental form · <?= e($r['student_no']) ?></title>
  <link rel="stylesheet" href="<?= e(asset($main_css)) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/rentals_area.css')) ?>">
</head>
<body>
  <div class="rn-toolbar">
    <a class="btn" href="<?= e(url('admin/rental_return.php', ['id' => $id])) ?>">&larr; Back</a>
    <button type="button" class="btn btn-primary" data-print>Print form</button>
  </div>
  <article class="rn-sheet" aria-label="Toga rental form">
    <div class="rn-org"><strong><?= e(config('shop.name', 'WMSU Garment Shop')) ?></strong><br><?= e(config('shop.office', 'Resource Generation Office')) ?></div>
    <h1>TOGA RENTAL FORM</h1>
    <dl>
      <dt>Student</dt><dd><?= e($r['student_name']) ?></dd>
      <dt>Student no.</dt><dd><?= e($r['student_no']) ?></dd>
      <dt>Course &amp; year</dt><dd><?= e(trim(($r['course_code'] ?? $r['level_name'] ?? '') . ' ' . ($r['year_level'] ?? ''))) ?>&nbsp;</dd>
      <dt>Contact no.</dt><dd><?= e($r['contact_no']) ?></dd>
      <dt>Order slip no. / ref.</dt><dd><?= e($r['order_no']) ?> / <?= e($r['order_ref']) ?></dd>
      <dt>OR number(s)</dt><dd><?= e(implode(', ', array_column($payments, 'or_no'))) ?>&nbsp;</dd>
      <dt>Toga</dt><dd><?= e($r['item_name']) ?></dd>
      <dt>Size</dt><dd><?= e($r['size_label']) ?></dd>
      <dt>Rental fee</dt><dd><?= e(money($fee)) ?></dd>
      <dt>Deposit (refundable)</dt><dd><?= $has_deposit ? e(money($r['deposit_amount'])) : 'None' ?></dd>
      <dt>Date released</dt><dd><?= $r['released_at'] ? e(format_date($r['released_at'], 'F j, Y')) : '&nbsp;' ?></dd>
      <dt>Due date (return)</dt><dd><strong><?= $r['due_date'] ? e(format_date($r['due_date'], 'F j, Y')) : 'To be announced by the shop' ?></strong></dd>
    </dl>

    <h2>Return rules</h2>
    <ol>
      <li>The toga must be returned on the due date shown above (the day after graduation of your course; the shop announces the date if it is not printed yet), at the Garment Shop, <?= e(config('shop.hours', '8:00 AM to 5:00 PM')) ?>.</li>
      <li>The client must present the <strong>official receipt (OR)</strong> together with this form. The admin clerk checks the condition of the toga.</li>
      <li><strong>Late fine:</strong> <?= e(money($per_day)) ?> for every day the toga is returned after the due date.</li>
      <li><strong>Damage or loss:</strong> the amount is decided by the manager and is paid by the client. A damaged or lost toga is removed from the shop's stock.</li>
      <?php if ($has_deposit): ?><li>The deposit of <?= e(money($r['deposit_amount'])) ?> is refundable when the toga is returned.</li><?php endif; ?>
    </ol>

    <div class="rn-sign">
      <div>Client's signature over printed name<small>Date: ____________________</small></div>
      <div>Admin clerk (<?= e($issued_by) ?>)<small>Date: ____________________</small></div>
    </div>
  </article>
  <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
