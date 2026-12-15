<?php
/** Record a refund for an order (manager/admin). The client's letter is required. */
require __DIR__ . '/_init.php';
$user = require_can('orders.override');
require_once AUTH_ROOT . '/includes/orders.php';
require_once AUTH_ROOT . '/includes/refunds.php';

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$order = $id > 0 ? ord_fetch($id) : null;
if (!$order) {
    staff_not_found();
}

if (is_post()) {
    csrf_require();
    $res = rf_record($id, $_POST, (int) $user['user_id']);
    if ($res['ok']) {
        flash_set('success', $res['message']);
        redirect('admin/order_view.php', ['id' => $id]);
    }
    flash_set('error', $res['message']);
    remember_input($_POST);
    redirect('admin/refund_record.php', ['id' => $id]);
}

$paid = rf_paid_cents($id);
$refunded = rf_refunded_cents($id);
$history = rf_list($id);

$page_title = 'Record refund';
$nav_active = 'orders';
require AUTH_ROOT . '/includes/staff_header.php';
?>
<link rel="stylesheet" href="<?= e(asset('css/orders.css')) ?>">
<p><a href="<?= e(url('admin/order_view.php', ['id' => $id])) ?>">&larr; Back to order <?= e($order['order_ref']) ?></a></p>

<section class="s6-card">
  <p>Customer: <strong><?= e($order['customer_name']) ?></strong> &middot; Paid: <strong><?= e(money($paid / 100)) ?></strong>
     &middot; Already refunded: <strong><?= e(money($refunded / 100)) ?></strong>
     &middot; Left to refund: <strong><?= e(money(($paid - $refunded) / 100)) ?></strong></p>
  <p class="s6-muted">The cashier pays the refund. Record it here after the client's letter is received and approved.</p>

  <?php if ($paid <= 0): ?>
    <p class="s6-empty">This order has no payment record, so there is nothing to refund.</p>
  <?php elseif ($paid - $refunded <= 0): ?>
    <p class="s6-empty">The full amount has already been refunded.</p>
  <?php else: ?>
  <form method="post" action="<?= e(url('admin/refund_record.php')) ?>" class="s6-form">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
    <label>Refund is for
      <select name="refund_type" required>
        <?php foreach (rf_types() as $k => $l): ?><option value="<?= e($k) ?>" <?= old('refund_type') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></label>
    <label>Amount (₱) <input type="text" name="amount" inputmode="decimal" required value="<?= e(old('amount')) ?>"></label>
    <label>Date of the client's refund letter <input type="date" name="letter_received_on" max="<?= e(date('Y-m-d')) ?>" required value="<?= e(old('letter_received_on')) ?>"></label>
    <label>Cashier reference no. <small class="s6-muted">optional</small> <input type="text" name="refund_ref_no" maxlength="30" value="<?= e(old('refund_ref_no')) ?>"></label>
    <label>Reason <textarea name="reason" rows="2" maxlength="255" required><?= e(old('reason')) ?></textarea></label>
    <button type="submit" class="btn btn-primary">Save refund record</button>
  </form>
  <?php endif; ?>
</section>

<?php if ($history): ?>
<section class="s6-card">
  <h2>Refund records</h2>
  <div class="s6-table-wrap"><table class="s6-table">
    <thead><tr><th>Recorded</th><th>For</th><th class="s6-num">Amount</th><th>Letter date</th><th>Cashier ref.</th><th>Approved by</th><th>Reason</th></tr></thead>
    <tbody>
    <?php foreach ($history as $r): ?>
      <tr>
        <td data-label="Recorded"><?= e(format_datetime($r['created_at'])) ?></td>
        <td data-label="For"><?= e(rf_types()[$r['refund_type']] ?? $r['refund_type']) ?></td>
        <td data-label="Amount" class="s6-num"><?= e(money($r['amount'])) ?></td>
        <td data-label="Letter date"><?= e(format_date($r['letter_received_on'])) ?></td>
        <td data-label="Cashier ref."><?= e($r['refund_ref_no'] ?? '—') ?></td>
        <td data-label="Approved by"><?= e($r['approved_by_name'] ?? '—') ?></td>
        <td data-label="Reason"><?= e($r['reason']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>
<?php require AUTH_ROOT . '/includes/staff_footer.php';
